<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Tenant;

/**
 * Calcula cuánto debe pagar una cuenta por un plan y ciclo, aplicando un cupón si es válido y, si cambia de plan
 * a mitad de periodo, el saldo a favor de los días que ya pagó y no alcanzará a usar.
 * El valor siempre se calcula en el servidor; el cliente nunca envía el monto a pagar.
 */
class SubscriptionQuote
{
    /**
     * @return array{plan: Plan, cycle: string, months: int, base: float, discount: float, credit: float, amount: float, coupon: Coupon|null, coupon_error: string|null}
     */
    public static function for(Tenant $tenant, Plan $plan, string $cycle, ?string $couponCode = null): array
    {
        $base = $plan->priceFor($cycle);
        $coupon = null;
        $couponError = null;

        if (filled($couponCode)) {
            $coupon = Coupon::findByCode($couponCode);
            $couponError = $coupon === null ? 'El cupón no existe.' : $coupon->rejectionReason($plan, $tenant);

            if ($couponError !== null) {
                $coupon = null;
            }
        }

        $discount = $coupon?->discountFor($base) ?? 0.0;
        $credit = min($tenant->unusedCreditFor($plan), max(0.0, $base - $discount));

        return [
            'plan' => $plan,
            'cycle' => $cycle,
            'months' => Plan::CYCLE_MONTHS[$cycle],
            'base' => $base,
            'discount' => $discount,
            'credit' => $credit,
            'amount' => round($base - $discount - $credit, 2),
            'coupon' => $coupon,
            'coupon_error' => $couponError,
        ];
    }
}
