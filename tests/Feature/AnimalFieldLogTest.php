<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\ReproductiveEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnimalFieldLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_calvings_and_sales_are_not_recorded_as_loose_field_log_entries(): void
    {
        $cow = Animal::factory()->create(['sex' => 'female', 'status' => 'active']);

        foreach (['calving', 'sale'] as $moduleType) {
            $this->post(route('animals.events.store', $cow), [
                'event_type' => $moduleType,
                'event_date' => today()->toDateString(),
                'title' => 'Registro suelto',
            ])->assertSessionHasErrors('event_type');
        }

        $this->assertSame(0, $cow->events()->count());
    }

    public function test_the_field_log_shows_reproductive_events_next_to_field_events(): void
    {
        $cow = Animal::factory()->create(['species' => 'bovine', 'sex' => 'female', 'status' => 'active']);
        $cow->events()->create(['event_type' => 'vaccination', 'event_date' => today()->subDays(3)->toDateString(), 'title' => 'Aftosa ciclo dos']);
        $diagnosis = ReproductiveEvent::factory()->for($cow)->create([
            'event_type' => 'pregnancy_diagnosis',
            'event_date' => today()->subDay()->toDateString(),
            'diagnosis_result' => 'pregnant',
            'expected_calving_date' => today()->addMonths(6)->toDateString(),
        ]);

        $this->get(route('animals.show', $cow))
            ->assertOk()
            ->assertSeeInOrder(['Bitácora de campo', 'Diagnóstico de preñez', 'Preñada', 'Vacunacion', 'Aftosa ciclo dos'])
            ->assertSee(route('reproduction.show', $diagnosis))
            ->assertSee('Celo, servicio, preñez o parto');
    }
}
