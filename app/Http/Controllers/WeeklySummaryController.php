<?php

namespace App\Http\Controllers;

use App\Models\Farm;
use App\Services\Billing\ModuleCatalog;
use App\Services\WeeklySummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Resumen semanal del hato, con botón para compartirlo por WhatsApp.
 */
class WeeklySummaryController extends Controller
{
    public function show(Request $request, WeeklySummaryService $summaries): View
    {
        $accessibleFarmIds = $request->user()->accessibleFarmIds();
        $filters = $request->validate([
            'farm_id' => ['nullable', 'integer', Rule::in($accessibleFarmIds)],
            'week' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $weekStart = isset($filters['week'])
            ? CarbonImmutable::parse($filters['week'])->startOfWeek()
            : WeeklySummaryService::lastWeekStart();
        $farmIds = isset($filters['farm_id']) ? [(int) $filters['farm_id']] : $accessibleFarmIds;
        $summary = $summaries->build($farmIds, $weekStart, ModuleCatalog::enabledFor($request->user()));
        $shareUrl = route('weekly-summary.show', array_filter(['week' => $weekStart->toDateString(), 'farm_id' => $filters['farm_id'] ?? null]));
        $nextWeek = $weekStart->addWeek();

        return view('weekly-summary.show', [
            'summary' => $summary,
            'period' => $summaries->period($summary),
            'whatsappText' => $summaries->whatsappText($summary, $shareUrl),
            'filters' => $filters,
            'farms' => Farm::query()->whereIn('id', $accessibleFarmIds)->orderBy('name')->get(['id', 'name']),
            'previousWeek' => $weekStart->subWeek()->toDateString(),
            'nextWeek' => $nextWeek->lessThanOrEqualTo(CarbonImmutable::today()) ? $nextWeek->toDateString() : null,
        ]);
    }
}
