<?php

namespace Tests\Unit;

use App\Services\WeatherAdvisor;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class WeatherAdvisorTest extends TestCase
{
    public function test_rain_at_the_heavy_threshold_is_an_alert_and_below_it_is_not(): void
    {
        $advisor = new WeatherAdvisor;

        $heavy = $advisor->alerts($this->forecast(upcomingRain: [0, 30.0, 0]));
        $light = $advisor->alerts($this->forecast(upcomingRain: [0, 29.9, 0]));

        $this->assertSame(['heavy_rain'], array_column($heavy, 'kind'));
        $this->assertSame('Lluvia fuerte mañana', $heavy[0]['title']);
        $this->assertSame([], array_column($light, 'kind'));
    }

    public function test_moderate_rain_needs_a_high_probability_to_warn(): void
    {
        $advisor = new WeatherAdvisor;

        $likely = $advisor->alerts($this->forecast(upcomingRain: [16, 0, 0], upcomingProbability: [70, 10, 10]));
        $unlikely = $advisor->alerts($this->forecast(upcomingRain: [16, 0, 0], upcomingProbability: [69, 10, 10]));

        $this->assertSame(['rain'], array_column($likely, 'kind'));
        $this->assertSame([], $unlikely);
    }

    public function test_dry_week_warns_and_recommends_checking_water_points_twice_a_day(): void
    {
        $advisor = new WeatherAdvisor;
        $forecast = $this->forecast(pastRain: 0.5, upcomingRain: [0, 1, 0]);

        $this->assertSame(['dry_spell'], array_column($advisor->alerts($forecast), 'kind'));
        $this->assertSame('Bebederos dos veces al día', $advisor->recommendations($forecast)[0]['title']);
    }

    public function test_saturated_soil_and_heat_are_ordered_by_severity(): void
    {
        $advisor = new WeatherAdvisor;
        $forecast = $this->forecast(pastRain: 60, lastThreeDaysRain: 55, upcomingMaximum: [36, 30, 30]);

        $alerts = $advisor->alerts($forecast);

        $this->assertSame(['heat', 'saturated_soil'], array_column($alerts, 'kind'));
        $this->assertSame('danger', $alerts[0]['level']);
    }

    public function test_heavy_rain_notifications_only_cover_the_requested_days(): void
    {
        $advisor = new WeatherAdvisor;
        $forecast = $this->forecast(upcomingRain: [0, 0, 45]);

        $this->assertSame([], $advisor->heavyRainAlerts($forecast, 1));
        $this->assertCount(1, $advisor->heavyRainAlerts($forecast, 2));
    }

    /**
     * @param  list<float|int>  $upcomingRain
     * @param  list<int>  $upcomingProbability
     * @param  list<float|int>  $upcomingMaximum
     * @return array<string, mixed>
     */
    private function forecast(
        float $pastRain = 14.0,
        float $lastThreeDaysRain = 6.0,
        array $upcomingRain = [0, 0, 0],
        array $upcomingProbability = [40, 40, 40],
        array $upcomingMaximum = [29, 29, 29],
    ): array {
        $today = CarbonImmutable::parse('2026-06-10');
        $days = [];

        for ($offset = -7; $offset < 0; $offset++) {
            $isRecent = $offset >= -3;
            $days[] = $this->day($today->addDays($offset), $today, $isRecent ? $lastThreeDaysRain / 3 : max(0, $pastRain - $lastThreeDaysRain) / 4);
        }

        foreach ($upcomingRain as $index => $rain) {
            $days[] = $this->day($today->addDays($index), $today, (float) $rain, $upcomingProbability[$index], (float) $upcomingMaximum[$index]);
        }

        return [
            'current' => ['observed_at' => $today->setTime(9, 0), 'temperature' => 26.0, 'apparent_temperature' => 27.0, 'humidity' => 70, 'precipitation' => 0.0, 'wind_speed' => 8.0, 'weather_code' => 2],
            'today' => $today,
            'days' => $days,
            'past_precipitation_mm' => $pastRain,
            'fetched_at' => $today,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function day(CarbonImmutable $date, CarbonImmutable $today, float $rain, int $probability = 40, float $maximum = 29.0): array
    {
        return [
            'date' => $date,
            'is_past' => $date->lt($today),
            'is_today' => $date->equalTo($today),
            'weather_code' => 2,
            'temperature_max' => $maximum,
            'temperature_min' => 21.0,
            'precipitation_sum' => $rain,
            'precipitation_probability' => $probability,
            'wind_speed_max' => 12.0,
        ];
    }
}
