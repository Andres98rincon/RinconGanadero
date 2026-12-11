<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionPayment>
 */
class SubscriptionPaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'plan_id' => Plan::factory(),
            'billing_cycle' => 'monthly',
            'months' => 1,
            'base_amount' => 50000,
            'discount_amount' => 0,
            'amount' => 50000,
            'method' => 'nequi',
            'reference' => fake()->numerify('M#######'),
            'paid_on' => now()->toDateString(),
        ];
    }
}
