<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Tenant;
use App\Services\Billing\ModuleCatalog;
use App\Services\Billing\TenantProvisioner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Ficha de un cliente: plan, estado, vencimiento, días de gracia y módulos activados o quitados a mano.
 */
class TenantController extends Controller
{
    public function create(): View
    {
        return view('platform.tenants.create', [
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'defaultPlan' => Plan::forRegistration(),
        ]);
    }

    /** Crea a mano la cuenta de un cliente (por ejemplo, uno que se vendió por teléfono). */
    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $validated = $request->validate([
            'account_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'farm_name' => ['required', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ], [
            'email.unique' => 'Ya existe un usuario con este correo.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        $plan = Plan::query()->findOrFail($validated['plan_id']);
        ['tenant' => $tenant, 'user' => $user] = $provisioner->provision($validated, $plan, $plan->is_free ? 0 : (int) ($validated['trial_days'] ?? 0));
        rescue(fn () => $user->sendEmailVerificationNotification());

        activity('platform')->performedOn($tenant)->causedBy($request->user())->event('tenant_created')->log("Creó la cuenta {$tenant->name}");

        return to_route('platform.tenants.show', $tenant)->with('success', 'La cuenta del cliente quedó creada. Le enviamos un correo para que confirme su dirección. Comparte la contraseña con el cliente por un canal privado.');
    }

    /** Acciones rápidas: suspender, reactivar o regalar días de prueba. */
    public function action(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['suspend', 'activate', 'trial'])],
            'days' => ['nullable', 'required_if:action,trial', 'integer', 'min:1', 'max:365'],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
        ], [
            'days.required_if' => 'Indica cuántos días de prueba quieres dar.',
        ]);

        $message = match ($validated['action']) {
            'suspend' => $this->suspend($tenant),
            'activate' => $this->activate($tenant),
            'trial' => $this->grantTrial($tenant, (int) $validated['days'], $validated['plan_id'] ?? null),
        };

        activity('platform')->performedOn($tenant)->causedBy($request->user())->event('tenant_'.$validated['action'])->log($message);

        return to_route('platform.tenants.show', $tenant)->with('success', $message);
    }

    private function suspend(Tenant $tenant): string
    {
        $tenant->update(['status' => 'suspended']);

        return "La cuenta {$tenant->name} quedó suspendida. Sus usuarios solo podrán ver su plan, pagar y escribir a soporte.";
    }

    private function activate(Tenant $tenant): string
    {
        $tenant->update(['status' => $tenant->trial_ends_at?->isFuture() ? 'trial' : 'active']);

        return "La cuenta {$tenant->name} quedó activa de nuevo.";
    }

    private function grantTrial(Tenant $tenant, int $days, ?int $planId): string
    {
        $plan = $planId ? Plan::query()->findOrFail($planId) : $tenant->plan;

        if (! $plan || $plan->is_free) {
            $plan = Plan::query()->where('is_free', false)->where('is_active', true)->orderBy('sort_order')->firstOrFail();
        }

        $startsFrom = $tenant->status === 'trial' && $tenant->trial_ends_at?->isFuture() ? $tenant->trial_ends_at->copy() : now();

        $tenant->update([
            'plan_id' => $plan->getKey(),
            'status' => 'trial',
            'trial_ends_at' => $startsFrom->addDays($days),
        ]);

        return "{$tenant->name} tiene prueba del plan {$plan->name} hasta el {$tenant->trial_ends_at->format('d/m/Y')}.";
    }

    public function show(Tenant $tenant): View
    {
        $tenant->load(['plan', 'users.roles', 'farms']);

        return view('platform.tenants.show', [
            'tenant' => $tenant,
            'state' => $tenant->subscriptionState(),
            'usage' => $tenant->usage(),
            'plans' => Plan::query()->orderBy('sort_order')->get(),
            'modules' => ModuleCatalog::all(),
            'overrides' => $tenant->moduleOverrides(),
            'payments' => $tenant->payments()->with(['plan', 'coupon', 'reviewer'])->latest()->get(),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
            'plan_id' => ['required', 'integer', Rule::exists('plans', 'id')],
            'status' => ['required', Rule::in(array_keys(Tenant::STATUSES))],
            'billing_cycle' => ['required', Rule::in(array_keys(Plan::CYCLE_MONTHS))],
            'trial_ends_at' => ['nullable', 'date', Rule::requiredIf($request->input('status') === 'trial')],
            'current_period_ends_at' => ['nullable', 'date'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['nullable', Rule::in(['plan', 'on', 'off'])],
        ], [
            'trial_ends_at.required' => 'Indica hasta cuándo va la prueba.',
        ]);

        $tenant->update(collect($validated)->except('modules')->all());
        $tenant->syncModuleOverrides(collect(ModuleCatalog::keys())
            ->mapWithKeys(fn (string $module): array => [$module => match ($validated['modules'][$module] ?? 'plan') {
                'on' => true,
                'off' => false,
                default => null,
            }])
            ->all());

        return to_route('platform.tenants.show', $tenant)->with('success', 'Los datos del cliente se actualizaron.');
    }
}
