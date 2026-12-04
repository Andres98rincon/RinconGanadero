<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreWeatherReadingRequest;
use App\Models\Farm;
use App\Models\WeatherReading;
use App\Services\WeatherAdvisor;
use App\Services\WeatherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class WeatherController extends Controller
{
    /** Máximo de fincas que se comparan en el resumen de lluvia. */
    private const OVERVIEW_FARM_LIMIT = 8;

    public function index(Request $request, WeatherService $weather, WeatherAdvisor $advisor): View
    {
        $filters = $request->validate([
            'farm_id' => ['nullable', 'integer'],
        ]);

        $farms = Farm::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'municipality', 'province', 'latitude', 'longitude']);

        $selectedFarm = $farms->firstWhere('id', (int) ($filters['farm_id'] ?? 0))
            ?? $farms->first(fn (Farm $farm): bool => $farm->hasCoordinates())
            ?? $farms->first();

        $forecast = $selectedFarm ? $weather->forecastFor($selectedFarm) : null;

        if ($selectedFarm && $forecast) {
            $weather->recordCurrentReading($selectedFarm, $forecast);
        }

        $overview = $farms
            ->filter(fn (Farm $farm): bool => $farm->hasCoordinates())
            ->take(self::OVERVIEW_FARM_LIMIT)
            ->map(function (Farm $farm) use ($weather, $advisor, $selectedFarm, $forecast): array {
                $farmForecast = $farm->is($selectedFarm) ? $forecast : $weather->forecastFor($farm);
                $upcoming = collect($farmForecast['days'] ?? [])->reject(fn (array $day): bool => $day['is_past']);
                $alerts = $farmForecast ? $advisor->alerts($farmForecast) : [];

                return [
                    'farm' => $farm,
                    'available' => $farmForecast !== null,
                    'today' => $upcoming->first(),
                    'next_days_rain' => round((float) $upcoming->take(3)->sum('precipitation_sum'), 1),
                    'week_rain' => round((float) $upcoming->sum('precipitation_sum'), 1),
                    'top_alert' => $alerts[0] ?? null,
                ];
            })
            ->values();

        $readings = $selectedFarm
            ? WeatherReading::query()
                ->where('farm_id', $selectedFarm->id)
                ->with('recorder:id,name')
                ->latest('observed_at')
                ->limit(30)
                ->get()
            : collect();

        return view('weather.index', [
            'farms' => $farms,
            'selectedFarm' => $selectedFarm,
            'forecast' => $forecast,
            'alerts' => $forecast ? $advisor->alerts($forecast) : [],
            'recommendations' => $forecast ? $advisor->recommendations($forecast) : [],
            'overview' => $overview,
            'readings' => $readings,
            'dailySummary' => $this->dailySummary($selectedFarm),
        ]);
    }

    public function storeReading(StoreWeatherReadingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        WeatherReading::query()->updateOrCreate(
            [
                'farm_id' => $validated['farm_id'],
                'observed_at' => Carbon::parse($validated['observed_at'])->startOfMinute(),
                'source' => WeatherReading::SOURCE_MANUAL,
            ],
            [
                'temperature_c' => $validated['temperature_c'],
                'relative_humidity' => $validated['relative_humidity'] ?? null,
                'precipitation_mm' => $validated['precipitation_mm'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'recorded_by' => $request->user()->id,
            ],
        );

        return redirect()->to(route('weather.index', ['farm_id' => $validated['farm_id']]).'#registro-clima')
            ->with('success', 'Medición de temperatura y humedad registrada.');
    }

    /**
     * Mínima, máxima, humedad media y lluvia de cada uno de los últimos siete días.
     *
     * @return Collection<int, array{date: Carbon, temperature_min: float, temperature_max: float, humidity: ?int, precipitation: float, count: int}>
     */
    private function dailySummary(?Farm $farm): Collection
    {
        if (! $farm) {
            return collect();
        }

        $from = today()->subDays(6)->startOfDay();

        return WeatherReading::query()
            ->where('farm_id', $farm->id)
            ->where('observed_at', '>=', $from)
            ->orderBy('observed_at')
            ->get(['observed_at', 'temperature_c', 'relative_humidity', 'precipitation_mm'])
            ->groupBy(fn (WeatherReading $reading): string => $reading->observed_at->toDateString())
            ->map(function (Collection $dayReadings, string $date): array {
                $humidity = $dayReadings->whereNotNull('relative_humidity')->avg('relative_humidity');

                return [
                    'date' => Carbon::parse($date),
                    'temperature_min' => (float) $dayReadings->min('temperature_c'),
                    'temperature_max' => (float) $dayReadings->max('temperature_c'),
                    'humidity' => $humidity === null ? null : (int) round($humidity),
                    'precipitation' => (float) $dayReadings->sum('precipitation_mm'),
                    'count' => $dayReadings->count(),
                ];
            })
            ->values();
    }
}
