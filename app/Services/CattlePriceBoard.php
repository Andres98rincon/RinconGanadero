<?php

namespace App\Services;

use App\Models\CattlePrice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Arma el tablero de precios del ganado: último precio por categoría, variaciones
 * frente a días anteriores e historiales listos para graficar.
 */
class CattlePriceBoard
{
    public const RANGES = [30, 90, 180, 365];

    public const CHART_WIDTH = 640;

    public const CHART_HEIGHT = 200;

    private const CHART_PADDING = 16;

    /** @var array<string, Collection<string, CattlePrice>> */
    private array $latestByZone = [];

    /** Colores de las líneas por zona en la gráfica comparativa. */
    public const ZONE_COLORS = ['#2f9e74', '#e0703a', '#3b82c4', '#8b5cf6', '#c2410c', '#0f766e', '#b45309', '#be185d'];

    /**
     * @return list<array{key: string, label: string, age: string, unit: string, icon: string, tone: string, latest: array{date: string, price: float, source: string|null}|null, previous: array{date: string, price: float}|null, change: float|null, change_pct: float|null, change_week_pct: float|null, change_month_pct: float|null, history: list<array{date: string, price: float}>, sparkline: string|null}>
     */
    public function categories(string $zone, int $rangeDays, ?Carbon $today = null): array
    {
        $today ??= today();
        $records = CattlePrice::query()
            ->where('zone', $zone)
            ->whereDate('recorded_on', '>=', $today->copy()->subDays(max($rangeDays, 31))->toDateString())
            ->whereDate('recorded_on', '<=', $today->toDateString())
            ->orderBy('recorded_on')
            ->get()
            ->groupBy('category');

        $latestRecords = $this->latestPerCategory($zone);

        return collect(CattlePrice::CATEGORIES)
            ->map(function (array $category, string $key) use ($records, $latestRecords, $rangeDays, $today): array {
                $series = $this->series($records->get($key, collect()));
                $latestRecord = $latestRecords->get($key);
                $latest = $latestRecord?->primaryPrice() !== null
                    ? ['date' => $latestRecord->recorded_on->toDateString(), 'price' => $latestRecord->primaryPrice(), 'source' => $latestRecord->source]
                    : null;
                $previous = $latest ? $this->previousRecord($latestRecord) : null;
                $history = $series->filter(fn (array $point): bool => $point['date'] >= $today->copy()->subDays($rangeDays)->toDateString())->values();

                return [
                    'key' => $key,
                    ...$category,
                    'latest' => $latest,
                    'previous' => $previous,
                    'change' => $latest && $previous ? round($latest['price'] - $previous['price'], 2) : null,
                    'change_pct' => $latest && $previous ? $this->percentChange($previous['price'], $latest['price']) : null,
                    'change_week_pct' => $latest ? $this->changeSince($series, $latest, 7) : null,
                    'change_month_pct' => $latest ? $this->changeSince($series, $latest, 30) : null,
                    'history' => $history->all(),
                    'sparkline' => $history->count() > 1 ? $this->polyline($history, 120, 36, 3) : null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Gráfica comparativa de una categoría entre zonas.
     *
     * @return array{series: list<array{zone: string, label: string, color: string, line: string, points: list<array{x: float, y: float, date: string, price: float}>, latest: float}>, minimum: float|null, maximum: float|null, start: string, end: string}
     */
    public function zoneComparison(string $category, int $rangeDays, ?Carbon $today = null): array
    {
        $today ??= today();
        $start = $today->copy()->subDays($rangeDays);
        $records = CattlePrice::query()
            ->where('category', $category)
            ->whereDate('recorded_on', '>=', $start->toDateString())
            ->whereDate('recorded_on', '<=', $today->toDateString())
            ->orderBy('recorded_on')
            ->get()
            ->groupBy('zone');

        $seriesByZone = collect(CattlePrice::ZONES)
            ->map(fn (string $label, string $zone): Collection => $this->series($records->get($zone, collect())))
            ->filter(fn (Collection $series): bool => $series->isNotEmpty());
        $allPrices = $seriesByZone->flatten(1)->pluck('price');
        $minimum = $allPrices->min();
        $maximum = $allPrices->max();
        $colorIndex = 0;

        $series = $seriesByZone->map(function (Collection $points, string $zone) use ($start, $today, $minimum, $maximum, &$colorIndex): array {
            $mapped = $points->map(fn (array $point): array => [
                ...$this->coordinates($point, $start, $today, (float) $minimum, (float) $maximum, self::CHART_WIDTH, self::CHART_HEIGHT, self::CHART_PADDING),
                'date' => $point['date'],
                'price' => $point['price'],
            ]);

            return [
                'zone' => $zone,
                'label' => CattlePrice::zoneLabel($zone),
                'color' => self::ZONE_COLORS[$colorIndex++ % count(self::ZONE_COLORS)],
                'line' => $mapped->map(fn (array $point): string => $point['x'].','.$point['y'])->implode(' '),
                'points' => $mapped->all(),
                'latest' => (float) $points->last()['price'],
            ];
        })->values()->all();

        return [
            'series' => $series,
            'minimum' => $minimum !== null ? (float) $minimum : null,
            'maximum' => $maximum !== null ? (float) $maximum : null,
            'start' => $start->toDateString(),
            'end' => $today->toDateString(),
        ];
    }

    /**
     * Último precio de cada categoría en cada zona, para comparar regiones.
     *
     * @return array<string, array<string, float|null>>
     */
    public function zoneMatrix(): array
    {
        $matrix = [];

        foreach (CattlePrice::CATEGORIES as $key => $category) {
            foreach (CattlePrice::ZONES as $zone => $label) {
                $matrix[$key][$zone] = $this->latestPerCategory($zone)->get($key)?->primaryPrice();
            }
        }

        return $matrix;
    }

    public function lastUpdate(string $zone): ?Carbon
    {
        $date = CattlePrice::query()->where('zone', $zone)->max('recorded_on');

        return $date ? Carbon::parse($date) : null;
    }

    /**
     * @return Collection<string, CattlePrice>
     */
    private function latestPerCategory(string $zone): Collection
    {
        return $this->latestByZone[$zone] ??= CattlePrice::query()
            ->where('zone', $zone)
            ->whereIn('recorded_on', CattlePrice::query()->selectRaw('MAX(recorded_on)')->where('zone', $zone)->groupBy('category'))
            ->orderByDesc('recorded_on')
            ->orderByDesc('id')
            ->get()
            ->unique('category')
            ->keyBy('category');
    }

    /**
     * @return array{date: string, price: float}|null
     */
    private function previousRecord(CattlePrice $latest): ?array
    {
        $previous = CattlePrice::query()
            ->where('zone', $latest->zone)
            ->where('category', $latest->category)
            ->whereDate('recorded_on', '<', $latest->recorded_on->toDateString())
            ->orderByDesc('recorded_on')
            ->first();

        return $previous?->primaryPrice() !== null
            ? ['date' => $previous->recorded_on->toDateString(), 'price' => $previous->primaryPrice()]
            : null;
    }

    /**
     * @param  Collection<int, CattlePrice>  $records
     * @return Collection<int, array{date: string, price: float}>
     */
    private function series(Collection $records): Collection
    {
        return $records
            ->filter(fn (CattlePrice $record): bool => $record->primaryPrice() !== null)
            ->map(fn (CattlePrice $record): array => ['date' => $record->recorded_on->toDateString(), 'price' => $record->primaryPrice()])
            ->values();
    }

    /**
     * @param  Collection<int, array{date: string, price: float}>  $series
     * @param  array{date: string, price: float}  $latest
     */
    private function changeSince(Collection $series, array $latest, int $days): ?float
    {
        $limit = Carbon::parse($latest['date'])->subDays($days)->toDateString();
        $reference = $series->filter(fn (array $point): bool => $point['date'] <= $limit)->last();

        return $reference ? $this->percentChange($reference['price'], $latest['price']) : null;
    }

    private function percentChange(float $from, float $to): ?float
    {
        return $from > 0 ? round(($to - $from) / $from * 100, 1) : null;
    }

    /**
     * @param  Collection<int, array{date: string, price: float}>  $points
     */
    private function polyline(Collection $points, int $width, int $height, int $padding): string
    {
        $start = Carbon::parse($points->first()['date']);
        $end = Carbon::parse($points->last()['date']);
        $minimum = (float) $points->min('price');
        $maximum = (float) $points->max('price');

        return $points
            ->map(function (array $point) use ($start, $end, $minimum, $maximum, $width, $height, $padding): string {
                $coordinates = $this->coordinates($point, $start, $end, $minimum, $maximum, $width, $height, $padding);

                return $coordinates['x'].','.$coordinates['y'];
            })
            ->implode(' ');
    }

    /**
     * @param  array{date: string, price: float}  $point
     * @return array{x: float, y: float}
     */
    private function coordinates(array $point, Carbon $start, Carbon $end, float $minimum, float $maximum, int $width, int $height, int $padding): array
    {
        $totalDays = max(1, $start->diffInDays($end));
        $priceRange = $maximum - $minimum ?: 1.0;
        $x = $padding + ($start->diffInDays(Carbon::parse($point['date'])) / $totalDays) * ($width - 2 * $padding);
        $y = $maximum === $minimum
            ? $height / 2
            : $height - $padding - (($point['price'] - $minimum) / $priceRange) * ($height - 2 * $padding);

        return ['x' => round($x, 1), 'y' => round($y, 1)];
    }
}
