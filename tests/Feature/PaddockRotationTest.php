<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\NotificationPreference;
use App\Models\Paddock;
use App\Services\LivestockNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaddockRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_animal_in_starts_grazing_and_last_animal_out_starts_rest(): void
    {
        $this->travelTo('2026-12-01');
        $paddock = Paddock::factory()->create();
        $first = Animal::factory()->create(['farm_id' => $paddock->farm_id, 'paddock_id' => $paddock->id]);

        $this->assertSame('2026-12-01', $paddock->fresh()->occupied_since->toDateString());

        $this->travelTo('2026-12-03');
        $second = Animal::factory()->create(['farm_id' => $paddock->farm_id, 'paddock_id' => $paddock->id]);
        $first->update(['paddock_id' => null]);

        $this->assertSame('2026-12-01', $paddock->fresh()->occupied_since->toDateString(), 'Sigue ocupado mientras quede un animal.');

        $this->travelTo('2026-12-06');
        $second->update(['status' => 'sold']);

        $paddock->refresh();
        $this->assertNull($paddock->occupied_since);
        $this->assertSame('2026-12-06', $paddock->vacated_at->toDateString());
    }

    public function test_index_shows_ready_resting_and_overdue_paddocks(): void
    {
        $this->travelTo('2026-12-10');
        $farm = Farm::factory()->create();
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Norte', 'vacated_at' => '2026-11-09']);
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Sur', 'vacated_at' => '2026-12-01', 'rest_days_target' => 20]);
        $grazing = Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Bajo', 'max_occupation_days' => 3]);
        Animal::factory()->create(['farm_id' => $farm->id, 'paddock_id' => $grazing->id]);
        $grazing->forceFill(['occupied_since' => '2026-12-05'])->saveQuietly();

        $this->get(route('paddocks.index', ['farm_id' => $farm->id]))
            ->assertOk()
            ->assertSeeText('Potrero Norte · Listo para entrar')
            ->assertSeeText('Potrero Bajo · Rotar animales')
            ->assertSeeText('Listo el 21/12/2026')
            ->assertDontSeeText('Potrero Sur · Listo para entrar');
    }

    public function test_stocking_rate_counts_only_active_animals_per_hectare(): void
    {
        $paddock = Paddock::factory()->create(['area_hectares' => 2]);
        Animal::factory()->count(2)->create(['farm_id' => $paddock->farm_id, 'paddock_id' => $paddock->id, 'current_weight_kg' => 450]);
        Animal::factory()->create(['farm_id' => $paddock->farm_id, 'paddock_id' => $paddock->id, 'current_weight_kg' => 450, 'status' => 'deceased']);

        $this->get(route('paddocks.index', ['farm_id' => $paddock->farm_id]))
            ->assertOk()
            ->assertSeeText('1,0 animales/ha')
            ->assertSeeText('1,00 UGG/ha');
    }

    public function test_ready_paddock_is_notified_once_per_rest_cycle(): void
    {
        $this->travelTo('2026-12-10');
        $user = auth()->user();
        $farm = Farm::factory()->create();
        $user->farms()->attach($farm);
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => true, 'lead_days' => 1, 'categories' => ['pasture']]);
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Norte', 'vacated_at' => '2026-11-01']);
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Sur', 'vacated_at' => '2026-12-05']);

        $service = app(LivestockNotificationService::class);

        $this->assertSame(1, $service->dispatchUpcoming());
        $this->assertSame(0, $service->dispatchUpcoming());
        $this->assertSame('Potrero listo para entrar: Potrero Norte', $user->fresh()->notifications->first()->data['title']);
    }

    public function test_rotation_settings_are_saved_and_validated(): void
    {
        $paddock = Paddock::factory()->create();
        $payload = [
            'farm_id' => $paddock->farm_id,
            'code' => $paddock->code,
            'name' => $paddock->name,
            'status' => 'active',
            'rest_days_target' => 35,
            'max_occupation_days' => 2,
            'last_fertilized_at' => today()->subDays(10)->toDateString(),
            'last_fumigated_at' => today()->subDays(3)->toDateString(),
        ];

        $this->put(route('paddocks.update', $paddock), $payload)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('paddocks', ['id' => $paddock->id, 'rest_days_target' => 35, 'max_occupation_days' => 2]);

        $this->put(route('paddocks.update', $paddock), ['rest_days_target' => 0, 'last_fumigated_at' => today()->addDay()->toDateString()] + $payload)
            ->assertSessionHasErrors(['rest_days_target', 'last_fumigated_at']);
    }
}
