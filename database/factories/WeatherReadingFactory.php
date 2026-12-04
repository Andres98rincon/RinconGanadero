<?php

namespace Database\Factories;

use App\Models\Farm;
use App\Models\WeatherReading;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeatherReading>
 */
class WeatherReadingFactory extends Factory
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
            'observed_at' => now()->startOfHour(),
            'temperature_c' => fake()->randomFloat(1, 18, 34),
            'relative_humidity' => fake()->numberBetween(45, 95),
            'precipitation_mm' => fake()->randomFloat(1, 0, 8),
            'wind_speed_kmh' => fake()->randomFloat(1, 0, 25),
            'weather_code' => fake()->randomElement([0, 1, 2, 3, 61, 80]),
            'source' => WeatherReading::SOURCE_FORECAST_SERVICE,
        ];
    }

    public function manual(): static
    {
        return $this->state(fn (): array => ['source' => WeatherReading::SOURCE_MANUAL, 'weather_code' => null]);
    }
}
