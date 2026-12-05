<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\ReproductiveEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeatForecastTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_cow_seen_in_heat_21_days_ago_is_flagged_for_heat_today(): void
    {
        $cow = $this->cow('CELO-1');
        ReproductiveEvent::factory()->for($cow)->create(['event_type' => 'heat', 'event_date' => today()->subDays(21)->toDateString()]);

        $this->get(route('reproduction.index'))->assertOk()->assertSee('CELO-1')->assertSee('Posible celo hoy');
        $this->get(route('animals.show', $cow))->assertOk()->assertSee('Posible celo hoy')->assertSee('Registrar celo visto');
    }

    public function test_the_cycle_rolls_forward_when_heats_were_not_recorded(): void
    {
        $cow = $this->cow('CELO-2');
        ReproductiveEvent::factory()->for($cow)->create(['event_type' => 'heat', 'event_date' => today()->subDays(38)->toDateString()]);

        $this->get(route('animals.show', $cow))->assertOk()->assertSee('Celo esperado en 4 días');
    }

    public function test_a_served_cow_that_did_not_return_to_heat_needs_a_pregnancy_check(): void
    {
        $cow = $this->cow('SERVIDA-1');
        ReproductiveEvent::factory()->for($cow)->create(['event_type' => 'artificial_insemination', 'event_date' => today()->subDays(30)->toDateString()]);

        $this->get(route('animals.show', $cow))->assertOk()->assertSee('No repitió celo: confirmar preñez');
    }

    public function test_a_pregnant_cow_is_not_expected_in_heat(): void
    {
        $cow = $this->cow('PRENADA-1', ['reproductive_status' => 'pregnant']);
        ReproductiveEvent::factory()->for($cow)->create(['event_type' => 'heat', 'event_date' => today()->subDays(21)->toDateString()]);

        $this->get(route('reproduction.index'))->assertOk()->assertDontSee('Posible celo hoy');
    }

    public function test_a_cow_without_heat_long_after_calving_is_flagged(): void
    {
        $cow = $this->cow('PARIDA-1');
        ReproductiveEvent::factory()->for($cow)->create(['event_type' => 'calving', 'event_date' => today()->subDays(75)->toDateString()]);

        $this->get(route('animals.show', $cow))->assertOk()->assertSee('Sin celo después del parto');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function cow(string $earTag, array $attributes = []): Animal
    {
        return Animal::factory()->create([
            'ear_tag' => $earTag,
            'name' => null,
            'species' => 'bovine',
            'sex' => 'female',
            'status' => 'active',
            'reproductive_status' => 'open',
            ...$attributes,
        ]);
    }
}
