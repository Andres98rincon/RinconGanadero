<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Services\Billing\ModuleCatalog;
use App\Services\HerdInsightService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pantalla «Alertas del hato»: lo que los datos dicen que hay que revisar, ordenado de lo más grave a lo menos.
 */
class HerdInsightController extends Controller
{
    public const TYPE_LABELS = [
        'open_days' => 'Reproducción',
        'unconfirmed_service' => 'Reproducción',
        'late_heifer' => 'Reproducción',
        'overdue_calving' => 'Partos',
        'lot_weight_gain' => 'Ganancia de peso',
        'weight_loss' => 'Ganancia de peso',
        'milk_drop' => 'Leche',
        'cow_milk_drop' => 'Leche',
    ];

    public function index(Request $request, HerdInsightService $insights): View
    {
        $accessibleFarmIds = $request->user()->accessibleFarmIds();
        $filters = $request->validate([
            'farm_id' => ['nullable', 'integer', Rule::in($accessibleFarmIds)],
            'group' => ['nullable', Rule::in(array_unique(self::TYPE_LABELS))],
        ]);
        $farmIds = isset($filters['farm_id']) ? [(int) $filters['farm_id']] : $accessibleFarmIds;
        $allInsights = $insights->forFarms($farmIds, modules: ModuleCatalog::enabledFor($request->user()));
        $visibleInsights = isset($filters['group'])
            ? $allInsights->filter(fn (array $insight): bool => self::TYPE_LABELS[$insight['type']] === $filters['group'])->values()
            : $allInsights;

        return view('insights.index', [
            'insights' => $visibleInsights,
            'groupCounts' => $allInsights->countBy(fn (array $insight): string => self::TYPE_LABELS[$insight['type']]),
            'highCount' => $allInsights->where('severity', 'high')->count(),
            'total' => $allInsights->count(),
            'filters' => $filters,
            'farms' => Farm::query()->whereIn('id', $accessibleFarmIds)->orderBy('name')->get(['id', 'name']),
            'farmNames' => Farm::query()->whereIn('id', $accessibleFarmIds)->pluck('name', 'id'),
        ]);
    }
}
