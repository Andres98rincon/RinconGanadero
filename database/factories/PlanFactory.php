<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name),
            'description' => fake()->sentence(),
            'price_monthly' => 50000,
            'price_yearly' => 500000,
            'is_free' => false,
            'is_active' => true,
            'is_default' => false,
            'trial_days' => 0,
            'max_farms' => null,
            'max_animals' => null,
            'max_users' => null,
            'sort_order' => 10,
        ];
    }

    public function free(): static
    {
        return $this->state(fn (): array => ['is_free' => true, 'price_monthly' => 0, 'price_yearly' => 0]);
    }

    /**
     * @param  list<string>  $modules
     */
    public function withModules(array $modules): static
    {
        return $this->afterCreating(fn (Plan $plan) => $plan->syncModules($modules));
    }
}
