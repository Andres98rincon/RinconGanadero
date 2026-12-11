<?php

namespace App\Http\Controllers;

use App\AccessControl;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Services\Billing\ModuleCatalog;
use App\Services\Billing\ModuleDemos;
use App\Services\Billing\SubscriptionQuote;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Mi plan": el administrador de la cuenta ve su plan, compara planes y reporta pagos con comprobante.
 */
class BillingController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = $this->tenant($request);

        return view('billing.index', [
            'tenant' => $tenant,
            'state' => $tenant->subscriptionState(),
            'effectivePlan' => $tenant->effectivePlan(),
            'usage' => $tenant->usage(),
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'modules' => ModuleCatalog::all(),
            'payments' => $tenant->payments()->with(['plan', 'coupon', 'media'])->latest()->limit(20)->get(),
            'hasPendingPayment' => $tenant->payments()->where('status', 'pending')->exists(),
            'paymentInstructions' => PlatformSetting::get('payment_instructions'),
            'preselectedPlanId' => $request->integer('plan') ?: null,
        ]);
    }

    /** Vista previa del valor a pagar con el cupón, para mostrarla antes de enviar el comprobante. */
    public function quote(Request $request): JsonResponse
    {
        $validated = $request->validate($this->quoteRules());
        $quote = SubscriptionQuote::for($this->tenant($request), Plan::query()->findOrFail($validated['plan_id']), $validated['billing_cycle'], $validated['coupon_code'] ?? null);

        return response()->json([
            'base' => $quote['base'],
            'discount' => $quote['discount'],
            'credit' => $quote['credit'],
            'amount' => $quote['amount'],
            'coupon_error' => $quote['coupon_error'],
            'coupon_summary' => $quote['coupon']?->summary(),
        ]);
    }

    public function storePayment(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            ...$this->quoteRules(),
            'method' => ['required', Rule::in(array_keys(SubscriptionPayment::METHODS))],
            'reference' => ['required', 'string', 'max:120'],
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subDays(60)->toDateString()],
            'proof' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'plan_id.required' => 'Elige el plan que pagaste.',
            'reference.required' => 'Escribe la referencia o número de la transacción.',
            'paid_on.before_or_equal' => 'La fecha de pago no puede ser futura.',
            'paid_on.after' => 'El pago debe ser de los últimos 60 días.',
            'proof.required' => 'Adjunta el comprobante del pago.',
            'proof.mimes' => 'El comprobante debe ser PDF, JPG, PNG o WEBP.',
            'proof.max' => 'El comprobante debe pesar como máximo 10 MB.',
        ]);

        if ($tenant->payments()->where('status', 'pending')->exists()) {
            return back()->withInput()->with('error', 'Ya tienes un pago por validar. Espera la respuesta antes de reportar otro.');
        }

        $plan = Plan::query()->findOrFail($validated['plan_id']);
        $quote = SubscriptionQuote::for($tenant, $plan, $validated['billing_cycle'], $validated['coupon_code'] ?? null);

        if ($quote['coupon_error'] !== null) {
            return back()->withInput()->withErrors(['coupon_code' => $quote['coupon_error']]);
        }

        $payment = $tenant->payments()->create([
            'plan_id' => $plan->getKey(),
            'coupon_id' => $quote['coupon']?->getKey(),
            'billing_cycle' => $quote['cycle'],
            'months' => $quote['months'],
            'base_amount' => $quote['base'],
            'discount_amount' => $quote['discount'],
            'credit_amount' => $quote['credit'],
            'amount' => $quote['amount'],
            'method' => $validated['method'],
            'reference' => $validated['reference'],
            'paid_on' => $validated['paid_on'],
            'submitted_by' => $request->user()->getKey(),
        ]);
        $payment->addMedia($request->file('proof'))->toMediaCollection('proof');

        Notification::send(
            User::query()->role(AccessControl::SUPER_ADMIN_ROLE)->get(),
            new PlatformNotification('support', 'Pago por validar de '.$tenant->name, $plan->name.' · $'.number_format((float) $quote['amount'], 0, ',', '.'), route('platform.payments.index')),
        );

        return to_route('billing.index')->with('success', 'Recibimos tu comprobante. Activaremos tu plan apenas validemos el pago.');
    }

    public function proof(Request $request, SubscriptionPayment $payment): BinaryFileResponse
    {
        abort_unless($payment->tenant_id === $this->tenant($request)->getKey(), 404);

        return $this->downloadProof($payment);
    }

    public function invoice(Request $request, SubscriptionPayment $payment): View
    {
        abort_unless($payment->tenant_id === $this->tenant($request)->getKey() && $payment->invoice_number !== null, 404);

        return static::invoiceView($payment);
    }

    public static function invoiceView(SubscriptionPayment $payment): View
    {
        return view('billing.invoice', [
            'payment' => $payment->load(['tenant', 'plan', 'coupon']),
            'issuer' => PlatformSetting::values(),
        ]);
    }

    /** Página que ve quien entra a un módulo que su plan no incluye. */
    public function locked(Request $request, string $module): View
    {
        abort_unless(array_key_exists($module, ModuleCatalog::MODULES), 404);

        return view('billing.locked', [
            'module' => $module,
            'details' => ModuleCatalog::MODULES[$module],
            'plansWithModule' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get()->filter->includesModule($module)->values(),
            'canManageBilling' => $request->user()->can('billing.manage'),
            'demoVideo' => static::demoVideoUrl($module),
            'demo' => ModuleDemos::for($module),
        ]);
    }

    /**
     * Video de demostración del módulo, si existe: public/videos/modulos/{módulo}.mp4 o .webm.
     * Así se agregan o cambian videos sin tocar el código.
     */
    public static function demoVideoUrl(string $module): ?string
    {
        foreach (['webm', 'mp4'] as $extension) {
            $path = "videos/modulos/{$module}.{$extension}";

            if (is_file(public_path($path))) {
                return asset($path);
            }
        }

        return null;
    }

    public static function downloadProof(SubscriptionPayment $payment): BinaryFileResponse
    {
        $proof = $payment->getFirstMedia('proof');
        abort_unless($proof && is_file($proof->getPath()), 404);

        return response()->download($proof->getPath(), $proof->file_name);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function quoteRules(): array
    {
        return [
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')->where('is_active', true)->where('is_free', false)],
            'billing_cycle' => ['required', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'coupon_code' => ['nullable', 'string', 'max:40'],
        ];
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->user()->tenant;
        abort_if($tenant === null, 404);

        return $tenant;
    }
}
