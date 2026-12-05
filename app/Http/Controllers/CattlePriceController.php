<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCattlePricesRequest;
use App\Models\CattlePrice;
use App\Services\CattlePriceBoard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CattlePriceController extends Controller
{
    private const DEFAULT_ZONE = 'meta';

    private const DEFAULT_CATEGORY = 'novillo_gordo';

    public function index(Request $request, CattlePriceBoard $board): View
    {
        $filters = $this->filters($request);

        return view('cattle-prices.index', [
            ...$filters,
            'zones' => CattlePrice::ZONES,
            'categoryOptions' => CattlePrice::CATEGORIES,
            'ranges' => CattlePriceBoard::RANGES,
            'categories' => $board->categories($filters['zone'], $filters['range']),
            'comparison' => $board->zoneComparison($filters['category'], $filters['range']),
            'matrix' => $board->zoneMatrix(),
            'lastUpdate' => $board->lastUpdate($filters['zone']),
            'chartWidth' => CattlePriceBoard::CHART_WIDTH,
            'chartHeight' => CattlePriceBoard::CHART_HEIGHT,
        ]);
    }

    /**
     * Consulta en JSON del precio del ganado por zona y categoría, para gráficas o integraciones.
     */
    public function data(Request $request, CattlePriceBoard $board): JsonResponse
    {
        $filters = $this->filters($request);

        return response()->json([
            'zone' => ['key' => $filters['zone'], 'label' => CattlePrice::zoneLabel($filters['zone'])],
            'range_days' => $filters['range'],
            'currency' => 'COP',
            'last_update' => $board->lastUpdate($filters['zone'])?->toDateString(),
            'categories' => collect($board->categories($filters['zone'], $filters['range']))
                ->map(fn (array $category): array => collect($category)->except(['sparkline', 'icon', 'tone'])->all())
                ->values(),
        ]);
    }

    public function create(Request $request): View
    {
        $input = $request->validate([
            'zone' => ['nullable', Rule::in(array_keys(CattlePrice::ZONES))],
            'recorded_on' => ['nullable', 'date', 'before_or_equal:today'],
        ]);
        $zone = $input['zone'] ?? self::DEFAULT_ZONE;
        $recordedOn = $input['recorded_on'] ?? today()->toDateString();
        $existing = CattlePrice::query()
            ->where('zone', $zone)
            ->whereDate('recorded_on', $recordedOn)
            ->get()
            ->keyBy('category');
        $previous = CattlePrice::query()
            ->where('zone', $zone)
            ->whereDate('recorded_on', '<', $recordedOn)
            ->orderByDesc('recorded_on')
            ->get()
            ->unique('category')
            ->keyBy('category');

        return view('cattle-prices.create', [
            'zone' => $zone,
            'recordedOn' => $recordedOn,
            'zones' => CattlePrice::ZONES,
            'categories' => CattlePrice::CATEGORIES,
            'existing' => $existing,
            'previous' => $previous,
            'source' => $existing->first()?->source,
        ]);
    }

    public function store(StoreCattlePricesRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $saved = 0;

        DB::transaction(function () use ($validated, $request, &$saved): void {
            foreach ($validated['prices'] as $category => $prices) {
                $perKilogram = $prices['price_per_kg'] ?? null;
                $perHead = $prices['price_per_head'] ?? null;
                $keys = ['zone' => $validated['zone'], 'category' => $category, 'recorded_on' => $validated['recorded_on']];

                if (blank($perKilogram) && blank($perHead)) {
                    CattlePrice::query()->where('zone', $keys['zone'])->where('category', $category)->whereDate('recorded_on', $keys['recorded_on'])->delete();

                    continue;
                }

                $price = CattlePrice::query()
                    ->where('zone', $keys['zone'])
                    ->where('category', $category)
                    ->whereDate('recorded_on', $keys['recorded_on'])
                    ->first() ?? new CattlePrice($keys);

                $price->fill([
                    'price_per_kg' => filled($perKilogram) ? $perKilogram : null,
                    'price_per_head' => filled($perHead) ? $perHead : null,
                    'source' => $validated['source'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'user_id' => $request->user()->id,
                ])->save();
                $saved++;
            }
        });

        return redirect()
            ->route('cattle-prices.index', ['zone' => $validated['zone']])
            ->with('success', $saved === 1 ? 'Se guardó 1 precio.' : "Se guardaron {$saved} precios.");
    }

    /**
     * @return array{zone: string, category: string, range: int}
     */
    private function filters(Request $request): array
    {
        $filters = $request->validate([
            'zone' => ['nullable', Rule::in(array_keys(CattlePrice::ZONES))],
            'category' => ['nullable', Rule::in(array_keys(CattlePrice::CATEGORIES))],
            'range' => ['nullable', 'integer', Rule::in(CattlePriceBoard::RANGES)],
        ]);

        return [
            'zone' => $filters['zone'] ?? self::DEFAULT_ZONE,
            'category' => $filters['category'] ?? self::DEFAULT_CATEGORY,
            'range' => (int) ($filters['range'] ?? CattlePriceBoard::RANGES[0]),
        ];
    }
}
