<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\Billing\ModuleCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Planes de suscripción: precio mensual y anual, límites y qué módulos son gratis o de pago.
 */
class PlanController extends Controller
{
    public function index(): View
    {
        return view('platform.plans.index', [
            'plans' => Plan::query()->withCount('tenants')->orderBy('sort_order')->get(),
            'modules' => ModuleCatalog::all(),
        ]);
    }

    public function create(): View
    {
        return view('platform.plans.form', ['plan' => null, 'modules' => ModuleCatalog::all(), 'selectedModules' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validated($request);

        DB::transaction(function () use ($validated): void {
            $plan = Plan::query()->create([...collect($validated)->except('modules')->all(), 'slug' => $this->uniqueSlug($validated['name'])]);
            $plan->syncModules($validated['modules'] ?? []);
            $this->keepSingleDefault($plan);
        });

        return to_route('platform.plans.index')->with('success', 'El plan se creó correctamente.');
    }

    public function edit(Plan $plan): View
    {
        return view('platform.plans.form', ['plan' => $plan, 'modules' => ModuleCatalog::all(), 'selectedModules' => $plan->moduleKeys()]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $validated = $this->validated($request, $plan);

        DB::transaction(function () use ($plan, $validated): void {
            $plan->update(collect($validated)->except('modules')->all());
            $plan->syncModules($validated['modules'] ?? []);
            $this->keepSingleDefault($plan);
        });

        return to_route('platform.plans.index')->with('success', 'El plan se actualizó. Los cambios de módulos aplican de inmediato a sus clientes.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Plan $plan = null): array
    {
        $request->merge([
            'is_free' => $request->boolean('is_free'),
            'is_active' => $request->boolean('is_active'),
            'is_default' => $request->boolean('is_default'),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans', 'name')->ignore($plan)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_free' => ['boolean'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'price_monthly' => ['exclude_if:is_free,true', 'required', 'numeric', 'min:0', 'max:100000000'],
            'price_yearly' => ['exclude_if:is_free,true', 'required', 'numeric', 'min:0', 'max:1000000000'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_farms' => ['nullable', 'integer', 'min:1'],
            'max_animals' => ['nullable', 'integer', 'min:1'],
            'max_users' => ['nullable', 'integer', 'min:1'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:255'],
            'modules' => ['nullable', 'array'],
            'modules.*' => ['string', Rule::in(ModuleCatalog::keys())],
        ], [
            'name.unique' => 'Ya existe un plan con ese nombre.',
            'price_monthly.required' => 'Indica el precio mensual.',
            'price_yearly.required' => 'Indica el precio anual.',
        ]);

        if ($validated['is_free']) {
            $validated['price_monthly'] = 0;
            $validated['price_yearly'] = 0;
        }

        if (! $validated['is_active'] && $validated['is_default']) {
            $validated['is_default'] = false;
        }

        return $validated;
    }

    /** Solo un plan puede ser el de registro de cuentas nuevas. */
    private function keepSingleDefault(Plan $plan): void
    {
        if ($plan->is_default) {
            Plan::query()->whereKeyNot($plan->getKey())->update(['is_default' => false]);
        }
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;
        $suffix = 2;

        while (Plan::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
