<?php

namespace Database\Factories;

use App\Models\Farm;
use App\Models\FarmLandmark;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FarmLandmark>
 */
class FarmLandmarkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'farm_id' => Farm::factory(),
            'type' => fake()->randomElement(array_keys(FarmLandmark::TYPES)),
            'name' => fake()->words(2, true),
            'latitude' => fake()->latitude(1, 11),
            'longitude' => fake()->longitude(-77, -70),
        ];
    }
}
