<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Cupones de descuento: porcentaje o valor fijo, vigencia, número de usos y restricción por plan o cliente.
 */
class CouponController extends Controller
{
    public function index(): View
    {
        return view('platform.coupons.index', [
            'coupons' => Coupon::query()->with(['plan', 'tenant'])->latest()->get(),
        ]);
    }

    public function create(): View
    {
        return view('platform.coupons.form', $this->formData(null));
    }

    public function store(Request $request): RedirectResponse
    {
        Coupon::query()->create($this->validated($request));

        return to_route('platform.coupons.index')->with('success', 'El cupón se creó correctamente.');
    }

    public function edit(Coupon $coupon): View
    {
        return view('platform.coupons.form', $this->formData($coupon));
    }

    public function update(Request $request, Coupon $coupon): RedirectResponse
    {
        $coupon->update($this->validated($request, $coupon));

        return to_route('platform.coupons.index')->with('success', 'El cupón se actualizó correctamente.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        if ($coupon->redemptions_count > 0) {
            $coupon->update(['is_active' => false]);

            return to_route('platform.coupons.index')->with('success', 'El cupón ya fue usado, así que se desactivó en lugar de eliminarse.');
        }

        $coupon->delete();

        return to_route('platform.coupons.index')->with('success', 'El cupón se eliminó.');
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Coupon $coupon): array
    {
        return [
            'coupon' => $coupon,
            'plans' => Plan::query()->where('is_free', false)->orderBy('sort_order')->get(),
            'tenants' => Tenant::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Coupon $coupon = null): array
    {
        $request->merge([
            'code' => mb_strtoupper(trim((string) $request->input('code'))),
            'is_active' => $request->boolean('is_active'),
        ]);

        return $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($coupon)],
            'description' => ['nullable', 'string', 'max:255'],
            'discount_type' => ['required', Rule::in(array_keys(Coupon::TYPES))],
            'discount_value' => ['required', 'numeric', 'gt:0', Rule::when($request->input('discount_type') === 'percent', ['max:100'])],
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')],
            'tenant_id' => ['nullable', 'integer', Rule::exists('tenants', 'id')],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_redemptions' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['boolean'],
        ], [
            'code.regex' => 'El código solo puede tener letras, números, guion y guion bajo (sin espacios).',
            'code.unique' => 'Ya existe un cupón con ese código.',
            'discount_value.max' => 'El porcentaje no puede ser mayor a 100.',
            'ends_at.after_or_equal' => 'La fecha final debe ser posterior a la inicial.',
        ]);
    }
}
