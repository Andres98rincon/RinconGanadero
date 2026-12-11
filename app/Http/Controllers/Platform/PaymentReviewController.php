<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\BillingController;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Notifications\PlatformNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Bandeja de pagos: el dueño de la plataforma revisa el comprobante y aprueba o rechaza.
 */
class PaymentReviewController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('estado', 'pending');
        $status = array_key_exists($status, SubscriptionPayment::STATUSES) || $status === 'all' ? $status : 'pending';

        return view('platform.payments.index', [
            'payments' => SubscriptionPayment::query()
                ->with(['tenant', 'plan', 'coupon', 'submitter', 'reviewer', 'media'])
                ->when($status !== 'all', fn ($query) => $query->where('status', $status))
                ->latest()
                ->paginate(20)
                ->withQueryString(),
            'status' => $status,
            'counts' => SubscriptionPayment::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function proof(SubscriptionPayment $payment): BinaryFileResponse
    {
        return BillingController::downloadProof($payment);
    }

    public function invoice(SubscriptionPayment $payment): View
    {
        abort_if($payment->invoice_number === null, 404);

        return BillingController::invoiceView($payment);
    }

    public function approve(Request $request, SubscriptionPayment $payment): RedirectResponse
    {
        if (! $payment->isPending()) {
            return back()->with('error', 'Este pago ya fue revisado.');
        }

        $notes = $request->validate(['review_notes' => ['nullable', 'string', 'max:500']])['review_notes'] ?? null;
        $payment->approve($request->user(), $notes);
        $payment->submitter?->notify(new PlatformNotification(
            'support',
            'Pago aprobado',
            'Tu plan '.$payment->plan->name.' está activo hasta el '.$payment->period_ends_at->format('d/m/Y').'. Ya puedes descargar tu factura '.$payment->invoice_number.'.',
            route('billing.index'),
        ));

        return back()->with('success', 'Pago aprobado: '.$payment->tenant->name.' tiene el plan '.$payment->plan->name.' hasta el '.$payment->period_ends_at->format('d/m/Y').'.');
    }

    public function reject(Request $request, SubscriptionPayment $payment): RedirectResponse
    {
        if (! $payment->isPending()) {
            return back()->with('error', 'Este pago ya fue revisado.');
        }

        $validated = $request->validate([
            'review_notes' => ['required', 'string', 'max:500'],
        ], ['review_notes.required' => 'Escribe el motivo del rechazo para que el cliente lo vea.']);
        $payment->reject($request->user(), $validated['review_notes']);
        $payment->submitter?->notify(new PlatformNotification('support', 'Pago no aprobado', $validated['review_notes'], route('billing.index')));

        return back()->with('success', 'Pago rechazado. El cliente verá el motivo en su plan.');
    }
}
