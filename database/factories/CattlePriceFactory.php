<?php

namespace Database\Factories;

use App\Models\CattlePrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CattlePrice>
 */
class CattlePriceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'zone' => fake()->randomElement(array_keys(CattlePrice::ZONES)),
            'category' => fake()->randomElement(array_keys(CattlePrice::CATEGORIES)),
            'recorded_on' => fake()->dateTimeBetween('-60 days', 'now')->format('Y-m-d'),
            'price_per_kg' => fake()->numberBetween(6500, 11500),
            'price_per_head' => null,
            'source' => 'Subasta local',
        ];
    }
}
