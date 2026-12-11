<?php

namespace Database\Factories;

use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'contact_email' => fake()->unique()->safeEmail(),
            'contact_phone' => '300'.fake()->numerify('#######'),
            'plan_id' => Plan::factory(),
            'status' => 'active',
            'billing_cycle' => 'monthly',
            'grace_days' => 5,
        ];
    }

    /** Cuenta al día en un plan de pago que vence en los días indicados (negativo: ya venció). */
    public function paidUntil(int $days): static
    {
        return $this->state(fn (): array => ['current_period_ends_at' => now()->addDays($days)]);
    }

    public function suspended(): static
    {
        return $this->state(fn (): array => ['status' => 'suspended']);
    }
}
