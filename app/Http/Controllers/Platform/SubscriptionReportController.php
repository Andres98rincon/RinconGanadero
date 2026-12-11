<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes de suscriptores: ingresos por mes, por plan y por medio de pago, clientes nuevos, por vencer y facturas.
 */
class SubscriptionReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $approved = SubscriptionPayment::query()
            ->with(['tenant', 'plan'])
            ->where('status', 'approved')
            ->whereBetween('reviewed_at', [$from, $to])
            ->orderByDesc('reviewed_at')
            ->get();

        $months = collect();
        for ($month = $from->copy()->startOfMonth(); $month->lte($to); $month->addMonth()) {
            $months[$month->format('Y-m')] = ['label' => $month->translatedFormat('M Y'), 'revenue' => 0.0, 'payments' => 0, 'signups' => 0];
        }

        foreach ($approved as $payment) {
            $key = $payment->reviewed_at->format('Y-m');
            if ($months->has($key)) {
                $row = $months[$key];
                $row['revenue'] += (float) $payment->amount;
                $row['payments']++;
                $months[$key] = $row;
            }
        }

        Tenant::query()->whereBetween('created_at', [$from, $to])->pluck('created_at')->each(function (Carbon $createdAt) use ($months): void {
            $key = $createdAt->format('Y-m');
            if ($months->has($key)) {
                $row = $months[$key];
                $row['signups']++;
                $months[$key] = $row;
            }
        });

        $tenants = Tenant::query()->with('plan')->get();

        return view('platform.reports.index', [
            'filters' => ['desde' => $from->toDateString(), 'hasta' => $to->toDateString()],
            'months' => $months,
            'totals' => [
                'revenue' => (float) $approved->sum('amount'),
                'discounts' => (float) $approved->sum('discount_amount'),
                'payments' => $approved->count(),
                'average' => $approved->count() > 0 ? (float) $approved->avg('amount') : 0,
            ],
            'byPlan' => $approved->groupBy(fn (SubscriptionPayment $payment): string => $payment->plan->name)->map(fn ($group): array => ['count' => $group->count(), 'revenue' => (float) $group->sum('amount')])->sortByDesc('revenue'),
            'byMethod' => $approved->groupBy('method')->map(fn ($group): array => ['count' => $group->count(), 'revenue' => (float) $group->sum('amount')])->sortByDesc('revenue'),
            'byState' => $tenants->countBy(fn (Tenant $tenant): string => $tenant->subscriptionState()),
            'invoices' => $approved,
        ]);
    }

    /** Facturas aprobadas del periodo en CSV (se abre en Excel). */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $payments = SubscriptionPayment::query()
            ->with(['tenant', 'plan', 'coupon'])
            ->where('status', 'approved')
            ->whereBetween('reviewed_at', [$from, $to])
            ->orderBy('invoice_number')
            ->get();

        return response()->streamDownload(function () use ($payments): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Factura', 'Fecha', 'Cliente', 'Correo', 'Plan', 'Ciclo', 'Desde', 'Hasta', 'Valor base', 'Descuento', 'Cupón', 'Total', 'Medio de pago', 'Referencia'], ';');

            // Evita que Excel interprete como fórmula un texto escrito por el cliente.
            $safe = fn (?string $value): ?string => $value !== null && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;

            foreach ($payments as $payment) {
                fputcsv($output, array_map($safe, [
                    $payment->invoice_number,
                    $payment->reviewed_at?->format('d/m/Y'),
                    $payment->tenant?->name,
                    $payment->tenant?->contact_email,
                    $payment->plan?->name,
                    $payment->billing_cycle === 'yearly' ? 'Anual' : 'Mensual',
                    $payment->period_starts_at?->format('d/m/Y'),
                    $payment->period_ends_at?->format('d/m/Y'),
                    number_format((float) $payment->base_amount, 0, ',', ''),
                    number_format((float) $payment->discount_amount, 0, ',', ''),
                    $payment->coupon?->code,
                    number_format((float) $payment->amount, 0, ',', ''),
                    SubscriptionPayment::METHODS[$payment->method] ?? $payment->method,
                    $payment->reference,
                ]), ';');
            }

            fclose($output);
        }, 'facturas-suscripciones-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $to = isset($validated['hasta']) ? Carbon::parse($validated['hasta'])->endOfDay() : now()->endOfDay();
        $from = isset($validated['desde']) ? Carbon::parse($validated['desde'])->startOfDay() : $to->copy()->subMonths(11)->startOfMonth();

        return [$from, $to];
    }
}
