<?php

namespace App\Services;

use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\ReproductiveEvent;
use Carbon\CarbonImmutable;

/**
 * Resumen de una semana (lunes a domingo) de las fincas indicadas: nacimientos, partos, preñeces, pesajes,
 * leche frente a la semana anterior y las alertas vigentes. También arma el texto listo para WhatsApp.
 *
 * @phpstan-type WeeklySummary array{
 *     start: CarbonImmutable, end: CarbonImmutable, farm_names: list<string>,
 *     births: array{total: int, females: int, males: int},
 *     calvings: int, pregnancies: int, services: int,
 *     weighings: array{count: int, average_kg: float|null},
 *     milk: array{total: float, daily_average: float, previous_total: float, change: float|null},
 *     alerts: array{total: int, high: int, top: list<string>},
 *     sections: array{reproduction: bool, weights: bool, milk: bool, alerts: bool},
 *     is_empty: bool
 * }
 */
class WeeklySummaryService
{
    public function __construct(private readonly HerdInsightService $insights) {}

    /**
     * Lunes de la última semana completa.
     */
    public static function lastWeekStart(?CarbonImmutable $today = null): CarbonImmutable
    {
        return ($today ?? CarbonImmutable::today())->startOfWeek()->subWeek();
    }

    /**
     * @param  list<int>  $farmIds
     * @return WeeklySummary
     */
    public function build(array $farmIds, CarbonImmutable $weekStart, ?array $modules = null): array
    {
        $has = fn (string $module): bool => $modules === null || in_array($module, $modules, true);
        $sections = [
            'reproduction' => $has('reproduction'),
            'weights' => $has('weights'),
            'milk' => $has('milk-production'),
            'alerts' => $has('herd-insights'),
        ];
        $start = $weekStart->startOfWeek();
        $end = $start->endOfWeek()->startOfDay();
        $range = [$start->toDateString(), $end->toDateString().' 23:59:59'];
        $previousRange = [$start->subWeek()->toDateString(), $end->subWeek()->toDateString().' 23:59:59'];

        $births = Animal::query()->whereIn('farm_id', $farmIds)->whereBetween('birth_date', $range);
        $reproductive = fn (string $type) => ReproductiveEvent::query()
            ->where('event_type', $type)
            ->whereBetween('event_date', $range)
            ->whereHas('animal', fn ($query) => $query->whereIn('farm_id', $farmIds));
        $weighings = AnimalEvent::query()
            ->where('event_type', 'weighing')
            ->whereNotNull('weight_kg')
            ->whereBetween('event_date', $range)
            ->whereHas('animal', fn ($query) => $query->whereIn('farm_id', $farmIds));
        $milk = fn (array $dates) => MilkProductionRecord::query()
            ->whereBetween('record_date', $dates)
            ->whereHas('animal', fn ($query) => $query->whereIn('farm_id', $farmIds));

        $milkTotal = $sections['milk'] ? (float) $milk($range)->sum('total_liters') : 0.0;
        $milkDays = $sections['milk'] ? (int) $milk($range)->distinct()->count('record_date') : 0;
        $previousMilk = $sections['milk'] ? (float) $milk($previousRange)->sum('total_liters') : 0.0;
        $currentInsights = $sections['alerts'] ? $this->insights->forFarms($farmIds, modules: $modules) : collect();

        $summary = [
            'start' => $start,
            'end' => $end,
            'farm_names' => Farm::query()->whereIn('id', $farmIds)->orderBy('name')->pluck('name')->all(),
            'births' => [
                'total' => (clone $births)->count(),
                'females' => (clone $births)->where('sex', 'female')->count(),
                'males' => (clone $births)->where('sex', 'male')->count(),
            ],
            'sections' => $sections,
            'calvings' => $sections['reproduction'] ? $reproductive('calving')->count() : 0,
            'pregnancies' => $sections['reproduction'] ? $reproductive('pregnancy_diagnosis')->where('diagnosis_result', 'pregnant')->count() : 0,
            'services' => $sections['reproduction'] ? $reproductive('natural_mating')->count() + $reproductive('artificial_insemination')->count() : 0,
            'weighings' => [
                'count' => $sections['weights'] ? (clone $weighings)->count() : 0,
                'average_kg' => $sections['weights'] && (clone $weighings)->count() > 0 ? round((float) (clone $weighings)->avg('weight_kg'), 1) : null,
            ],
            'milk' => [
                'total' => round($milkTotal, 1),
                'daily_average' => $milkDays > 0 ? round($milkTotal / $milkDays, 1) : 0.0,
                'previous_total' => round($previousMilk, 1),
                'change' => $previousMilk > 0 && $milkTotal > 0 ? round(($milkTotal - $previousMilk) / $previousMilk * 100, 1) : null,
            ],
            'alerts' => [
                'total' => $currentInsights->count(),
                'high' => $currentInsights->where('severity', 'high')->count(),
                'top' => $currentInsights->take(3)->pluck('title')->all(),
            ],
        ];

        $summary['is_empty'] = $summary['births']['total'] === 0
            && $summary['calvings'] === 0
            && $summary['pregnancies'] === 0
            && $summary['services'] === 0
            && $summary['weighings']['count'] === 0
            && $summary['milk']['total'] == 0
            && $summary['alerts']['total'] === 0;

        return $summary;
    }

    /**
     * Texto con el formato de WhatsApp (*negrita*), listo para compartir.
     *
     * @param  WeeklySummary  $summary
     */
    public function whatsappText(array $summary, string $url): string
    {
        $lines = [
            '🐄 *Resumen semanal — '.(implode(', ', $summary['farm_names']) ?: config('app.name')).'*',
            '_'.$this->period($summary).'_',
            '',
            '🍼 *Nacimientos:* '.$summary['births']['total'].($summary['births']['total'] > 0 ? ' ('.$summary['births']['females'].' hembras, '.$summary['births']['males'].' machos)' : ''),
            $summary['sections']['reproduction'] ? '🐮 *Partos:* '.$summary['calvings'].'   ❤️ *Preñeces confirmadas:* '.$summary['pregnancies'].'   💉 *Servicios:* '.$summary['services'] : null,
            $summary['sections']['weights'] ? '⚖️ *Pesajes:* '.$summary['weighings']['count'].($summary['weighings']['average_kg'] !== null ? ' · promedio '.$this->number($summary['weighings']['average_kg'], 1).' kg' : '') : null,
            $summary['sections']['milk'] ? '🥛 *Leche:* '.$this->number($summary['milk']['total'], 1).' L'.($summary['milk']['daily_average'] > 0 ? ' · '.$this->number($summary['milk']['daily_average'], 1).' L/día' : '').$this->milkChangeText($summary) : null,
        ];
        $lines = array_values(array_filter($lines, fn (?string $line): bool => $line !== null));

        if ($summary['alerts']['total'] > 0) {
            $lines[] = '';
            $lines[] = '⚠️ *Alertas por revisar: '.$summary['alerts']['total'].'*'.($summary['alerts']['high'] > 0 ? ' ('.$summary['alerts']['high'].' urgentes)' : '');

            foreach ($summary['alerts']['top'] as $title) {
                $lines[] = '• '.$title;
            }
        } else {
            $lines[] = '';
            $lines[] = '✅ Sin alertas: el hato va bien.';
        }

        $lines[] = '';
        $lines[] = 'Ver detalle: '.$url;

        return implode("\n", $lines);
    }

    /**
     * @param  WeeklySummary  $summary
     */
    public function period(array $summary): string
    {
        $format = fn (CarbonImmutable $date): string => $date->locale('es')->translatedFormat('j \\d\\e F');

        return 'Del '.$format($summary['start']).' al '.$format($summary['end']);
    }

    /**
     * @param  WeeklySummary  $summary
     */
    private function milkChangeText(array $summary): string
    {
        $change = $summary['milk']['change'];

        if ($change === null) {
            return '';
        }

        return ' ('.($change >= 0 ? '▲ +' : '▼ ').$this->number($change, 1).' % vs. semana anterior)';
    }

    private function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }
}
