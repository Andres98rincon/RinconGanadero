<?php

namespace App\Services;

use App\Models\ReproductiveEvent;
use Illuminate\Support\Carbon;

/**
 * Estima el próximo celo (calor) de una vaca a partir de su último evento reproductivo.
 *
 * Ciclo estral bovino: 21 días (18 a 24). Tras el parto el primer celo útil aparece
 * normalmente entre los 35 y 60 días. Una vaca servida que no repite celo a los 21 días
 * probablemente quedó preñada y se debe confirmar con diagnóstico.
 */
class HeatCycleForecast
{
    public const CYCLE_DAYS = 21;

    public const WINDOW_DAYS = 2;

    public const POSTPARTUM_FIRST_HEAT_DAYS = 45;

    public const POSTPARTUM_WINDOW_START_DAYS = 35;

    public const POSTPARTUM_WINDOW_END_DAYS = 60;

    public const SIGNS = [
        'Se deja montar y se queda quieta (signo más seguro)',
        'Monta a otras vacas y está inquieta',
        'Moco claro y elástico como clara de huevo',
        'Vulva hinchada y enrojecida',
        'Muge más, come menos y baja la leche',
        'Pelo revuelto en la cola o la grupa',
    ];

    /**
     * @return array{status: string, label: string, expected_on: Carbon, window_start: Carbon, window_end: Carbon, days_until: int, basis: string, advice: string}|null
     */
    public function forecast(?ReproductiveEvent $latestEvent, ?string $reproductiveStatus = null, ?Carbon $today = null): ?array
    {
        $today = ($today ?? today())->copy()->startOfDay();

        if (! $latestEvent || $reproductiveStatus === 'pregnant') {
            return null;
        }

        $eventDate = $latestEvent->event_date->copy()->startOfDay();

        return match ($latestEvent->event_type) {
            'heat', 'abortion' => $this->nextCycle($eventDate, $today, $latestEvent->event_type === 'heat'
                ? 'Último celo visto el '.$eventDate->format('d/m/Y')
                : 'Aborto registrado el '.$eventDate->format('d/m/Y')),
            'natural_mating', 'artificial_insemination' => $this->returnAfterService($eventDate, $today),
            'pregnancy_diagnosis' => $latestEvent->diagnosis_result === 'pregnant'
                ? null
                : $this->nextCycle($eventDate, $today, 'Diagnóstico negativo el '.$eventDate->format('d/m/Y')),
            'calving' => $this->firstHeatAfterCalving($eventDate, $today),
            default => null,
        };
    }

    /**
     * @return array{status: string, label: string, expected_on: Carbon, window_start: Carbon, window_end: Carbon, days_until: int, basis: string, advice: string}
     */
    private function nextCycle(Carbon $lastDate, Carbon $today, string $basis): array
    {
        $expected = $lastDate->copy()->addDays(self::CYCLE_DAYS);

        while ($expected->copy()->addDays(self::WINDOW_DAYS)->lessThan($today)) {
            $expected->addDays(self::CYCLE_DAYS);
        }

        return $this->build($expected, self::WINDOW_DAYS, self::WINDOW_DAYS, $today, $basis, 'Observe la vaca mañana y tarde; sirva unas 12 horas después de verla quieta.');
    }

    /**
     * @return array{status: string, label: string, expected_on: Carbon, window_start: Carbon, window_end: Carbon, days_until: int, basis: string, advice: string}
     */
    private function returnAfterService(Carbon $serviceDate, Carbon $today): array
    {
        $expected = $serviceDate->copy()->addDays(self::CYCLE_DAYS);
        $basis = 'Servida el '.$serviceDate->format('d/m/Y');
        $forecast = $this->build($expected, 3, 3, $today, $basis, 'Si repite celo, el servicio no pegó: vuelva a servirla.');

        if ($forecast['status'] === 'past') {
            $forecast['status'] = 'confirm';
            $forecast['label'] = 'No repitió celo: confirmar preñez';
            $forecast['advice'] = 'Programe el diagnóstico de preñez (palpación o ecografía desde los 35 días del servicio).';
        }

        return $forecast;
    }

    /**
     * @return array{status: string, label: string, expected_on: Carbon, window_start: Carbon, window_end: Carbon, days_until: int, basis: string, advice: string}
     */
    private function firstHeatAfterCalving(Carbon $calvingDate, Carbon $today): array
    {
        $expected = $calvingDate->copy()->addDays(self::POSTPARTUM_FIRST_HEAT_DAYS);
        $forecast = $this->build(
            $expected,
            self::POSTPARTUM_FIRST_HEAT_DAYS - self::POSTPARTUM_WINDOW_START_DAYS,
            self::POSTPARTUM_WINDOW_END_DAYS - self::POSTPARTUM_FIRST_HEAT_DAYS,
            $today,
            'Parió el '.$calvingDate->format('d/m/Y'),
            'Primer celo después del parto: lo ideal es servirla entre los 45 y 90 días.',
        );

        if ($forecast['status'] === 'past') {
            $forecast['status'] = 'overdue';
            $forecast['label'] = 'Sin celo después del parto';
            $forecast['advice'] = 'Pasaron más de 60 días sin celo registrado: revise condición corporal y consulte al veterinario.';
        }

        return $forecast;
    }

    /**
     * @return array{status: string, label: string, expected_on: Carbon, window_start: Carbon, window_end: Carbon, days_until: int, basis: string, advice: string}
     */
    private function build(Carbon $expected, int $daysBefore, int $daysAfter, Carbon $today, string $basis, string $advice): array
    {
        $windowStart = $expected->copy()->subDays($daysBefore);
        $windowEnd = $expected->copy()->addDays($daysAfter);
        $daysUntil = (int) $today->diffInDays($expected, false);

        [$status, $label] = match (true) {
            $today->betweenIncluded($windowStart, $windowEnd) => ['in_window', $daysUntil === 0 ? 'Posible celo hoy' : 'En ventana de celo'],
            $today->lessThan($windowStart) => ['upcoming', $daysUntil === 1 ? 'Celo esperado mañana' : "Celo esperado en {$daysUntil} días"],
            default => ['past', 'Ventana de celo pasada'],
        };

        return [
            'status' => $status,
            'label' => $label,
            'expected_on' => $expected,
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'days_until' => $daysUntil,
            'basis' => $basis,
            'advice' => $advice,
        ];
    }
}
