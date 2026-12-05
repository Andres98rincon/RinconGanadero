<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\Farm;
use App\Models\OfflineSyncOperation;
use App\Models\Paddock;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OfflineReplayTest extends TestCase
{
    use RefreshDatabase;

    private const DEVICE = 'device-test-0001';

    public function test_a_form_captured_offline_is_applied_once_when_resent(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create(['status' => 'active']);
        $operationId = (string) Str::uuid();
        $event = ['event_type' => 'vaccination', 'event_date' => today()->toDateString(), 'title' => 'Aftosa en campo'];

        $this->replay('POST', route('animals.events.store', $animal), $event, $operationId, $animal->farm_id)
            ->assertOk()
            ->assertJsonPath('status', 'synced');
        $this->replay('POST', route('animals.events.store', $animal), $event, $operationId, $animal->farm_id)
            ->assertOk()
            ->assertJsonPath('duplicate', true);

        $this->assertSame(1, AnimalEvent::query()->where('title', 'Aftosa en campo')->count());
        $this->assertDatabaseHas('offline_sync_operations', ['id' => $operationId, 'status' => 'synced', 'device_id' => self::DEVICE, 'farm_id' => $animal->farm_id]);
        $this->get(route('dashboard'))->assertDontSee('Evento agregado a la ficha.');
    }

    public function test_a_record_is_not_sent_to_a_farm_other_than_the_one_it_was_captured_for(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create(['status' => 'active']);
        $otherFarm = Farm::factory()->create();

        $this->replay('POST', route('weights.store'), ['animal_id' => $animal->id, 'event_date' => today()->toDateString(), 'weight_kg' => '410'], (string) Str::uuid(), $otherFarm->id)
            ->assertForbidden()
            ->assertJsonPath('status', 'denied');

        $this->assertSame(0, AnimalEvent::query()->count());
    }

    public function test_an_operator_cannot_sync_records_of_a_farm_they_do_not_belong_to(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $animal = Animal::factory()->for(Farm::factory())->create(['status' => 'active']);
        $operator = User::factory()->create();
        $operator->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $this->actingAs($operator);

        $this->replay('POST', route('weights.store'), ['animal_id' => $animal->id, 'event_date' => today()->toDateString(), 'weight_kg' => '410'], (string) Str::uuid(), $animal->farm_id)
            ->assertForbidden()
            ->assertJsonPath('status', 'denied');

        $this->assertSame(0, AnimalEvent::query()->count());
    }

    public function test_invalid_data_is_kept_for_review_without_saving(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create(['status' => 'active']);
        $operationId = (string) Str::uuid();

        $this->replay('POST', route('weights.store'), ['animal_id' => $animal->id, 'event_date' => today()->addDay()->toDateString(), 'weight_kg' => '0'], $operationId, $animal->farm_id)
            ->assertUnprocessable()
            ->assertJsonPath('status', 'invalid');

        $this->assertSame(0, AnimalEvent::query()->count());
        $this->assertDatabaseHas('offline_sync_operations', ['id' => $operationId, 'status' => 'invalid']);
    }

    public function test_actions_outside_the_offline_list_are_refused(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create();

        $this->replay('DELETE', route('animals.destroy', $animal), [], (string) Str::uuid(), $animal->farm_id)
            ->assertForbidden()
            ->assertJsonPath('status', 'denied');

        $this->assertNotSoftDeleted($animal);
    }

    public function test_an_animal_registered_offline_returns_its_new_id(): void
    {
        $farm = Farm::factory()->create();

        $response = $this->replay('POST', route('animals.store'), $this->animalForm(['ear_tag' => 'CAMPO-01', 'farm_id' => $farm->id]), (string) Str::uuid(), $farm->id)
            ->assertOk()
            ->assertJsonPath('status', 'synced');

        $this->assertSame(Animal::query()->where('ear_tag', 'CAMPO-01')->value('id'), $response->json('resource_id'));
    }

    public function test_an_offline_edit_keeps_changes_made_on_the_server_to_other_fields(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create(['name' => 'Lucera', 'color' => 'Blanca']);
        $form = $this->animalForm($animal->only(['ear_tag', 'farm_id', 'species', 'breed_id', 'sex', 'birth_date']) + ['name' => 'Lucera', 'color' => 'Pinta']);
        $animal->update(['name' => 'Lucera II']);

        $this->replay('PUT', route('animals.update', $animal), $form + ['_offline_original' => ['color' => 'Blanca']], (string) Str::uuid(), $animal->farm_id)
            ->assertOk()
            ->assertJsonPath('status', 'synced');

        $this->assertSame(['Lucera II', 'Pinta'], [$animal->fresh()->name, $animal->fresh()->color]);
    }

    public function test_editing_the_same_field_on_two_devices_is_a_conflict_until_the_user_decides(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create(['name' => 'Lucera']);
        $form = $this->animalForm($animal->only(['ear_tag', 'farm_id', 'species', 'breed_id', 'sex', 'birth_date']) + ['name' => 'Lucerita']) + ['_offline_original' => ['name' => 'Lucera']];
        $operationId = (string) Str::uuid();
        $animal->update(['name' => 'La Lucera']);

        $this->replay('PUT', route('animals.update', $animal), $form, $operationId, $animal->farm_id)
            ->assertStatus(409)
            ->assertJsonPath('status', 'conflict')
            ->assertJsonPath('fields.0.field', 'name')
            ->assertJsonPath('fields.0.server', 'La Lucera')
            ->assertJsonPath('fields.0.device', 'Lucerita');
        $this->assertSame('La Lucera', $animal->fresh()->name);
        $this->assertDatabaseHas('offline_sync_operations', ['id' => $operationId, 'status' => 'conflict']);

        $this->replay('PUT', route('animals.update', $animal), $form + ['_offline_force' => '1'], $operationId, $animal->farm_id)
            ->assertOk()
            ->assertJsonPath('status', 'synced');

        $this->assertSame('Lucerita', $animal->fresh()->name);
        $this->assertDatabaseHas('offline_sync_operations', ['id' => $operationId, 'status' => 'synced', 'resolution' => 'applied_device']);
    }

    public function test_keeping_the_server_version_closes_the_conflict_and_preserves_the_device_copy(): void
    {
        $operation = OfflineSyncOperation::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => auth()->id(), 'device_id' => self::DEVICE, 'route_name' => 'animals.update',
            'method' => 'PUT', 'status' => 'conflict', 'payload' => ['name' => 'Lucerita'],
        ]);
        $foreign = OfflineSyncOperation::query()->create([
            'id' => (string) Str::uuid(), 'user_id' => User::factory()->create()->id, 'device_id' => self::DEVICE, 'route_name' => 'animals.update',
            'method' => 'PUT', 'status' => 'conflict',
        ]);

        $this->postJson(route('offline.operations.resolve', $operation->id))->assertOk()->assertJsonPath('resolution', 'kept_server');
        $this->postJson(route('offline.operations.resolve', $foreign->id))->assertNotFound();

        $this->assertSame(['name' => 'Lucerita'], $operation->fresh()->payload);
        $this->getJson(route('offline.operations'))->assertOk()->assertJsonCount(1, 'operations');
    }

    public function test_the_farm_snapshot_is_complete_first_and_incremental_afterwards(): void
    {
        $farm = Farm::factory()->create(['boundary_geojson' => ['type' => 'Polygon', 'coordinates' => [[[-73.6, 4.1], [-73.5, 4.1], [-73.5, 4.2], [-73.6, 4.1]]]]]);
        $paddock = Paddock::factory()->for($farm)->create();
        $kept = Animal::factory()->for($farm)->create(['ear_tag' => 'SNAP-1', 'updated_at' => now()->subDay()]);
        $sold = Animal::factory()->for($farm)->create(['ear_tag' => 'SNAP-2', 'updated_at' => now()->subDay()]);
        Animal::factory()->for(Farm::factory())->create(['ear_tag' => 'OTRA-FINCA']);

        $full = $this->getJson(route('offline.snapshot', ['farm_id' => $farm->id]))
            ->assertOk()
            ->assertJsonPath('full', true)
            ->assertJsonCount(2, 'animals')
            ->assertJsonPath('paddocks.0.id', $paddock->id)
            ->assertJsonPath('map.max_zoom', 15)
            ->assertJsonPath('map.bbox', [-73.604, 4.096, -73.496, 4.204])
            ->assertDontSee('OTRA-FINCA');

        $sold->delete();
        $kept->update(['name' => 'Cambiada']);

        $this->getJson(route('offline.snapshot', ['farm_id' => $farm->id, 'since' => now()->subMinute()->toIso8601String()]))
            ->assertOk()
            ->assertJsonPath('full', false)
            ->assertJsonCount(1, 'animals')
            ->assertJsonPath('animals.0.name', 'Cambiada')
            ->assertJsonPath('current_ids.animals', [$kept->id])
            ->assertJsonPath('map', null);

        $this->assertNotEmpty($full->json('catalogs.event_types'));
    }

    public function test_the_field_mode_page_and_offline_ready_forms_are_available(): void
    {
        $animal = Animal::factory()->for(Farm::factory())->create();

        $this->get(route('offline.app'))->assertOk()->assertSee('data-field-app', false)->assertSee('Modo campo');
        $this->get(route('animals.edit', $animal))->assertOk()->assertSee('data-offline-form="animal-update"', false)->assertSee('data-offline-edit', false);
        $this->get(route('animals.create'))->assertOk()->assertSee('data-offline-form="animal-create"', false);
        $this->get(route('animal-movements.create'))->assertOk()->assertSee('data-offline-form="movement"', false);
    }

    public function test_a_paddock_drawn_offline_is_saved_on_the_map_of_its_farm(): void
    {
        $farm = Farm::factory()->create(['latitude' => 4.1, 'longitude' => -73.6]);
        $paddock = Paddock::factory()->for($farm)->create();
        $geometry = json_encode(['type' => 'Polygon', 'coordinates' => [[[-73.601, 4.101], [-73.600, 4.101], [-73.600, 4.102], [-73.601, 4.101]]]]);

        $this->replay('PUT', route('farms.map.paddocks.update', [$farm, $paddock]), ['geometry' => $geometry, 'allow_outside' => '1'], (string) Str::uuid(), $farm->id)
            ->assertOk()
            ->assertJsonPath('status', 'synced');
        $this->replay('PUT', route('farms.map.paddocks.update', [$farm, $paddock]), ['geometry' => $geometry], (string) Str::uuid(), Farm::factory()->create()->id)
            ->assertForbidden();

        $this->assertNotNull($paddock->fresh()->boundary_geojson);
    }

    public function test_the_snapshot_of_an_inaccessible_farm_is_refused(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $operator = User::factory()->create();
        $operator->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $this->actingAs($operator);

        $this->getJson(route('offline.snapshot', ['farm_id' => Farm::factory()->create()->id]))->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function replay(string $method, string $url, array $data, string $operationId, int $farmId): TestResponse
    {
        return $this->json($method, $url, $data, [
            'X-Offline-Operation' => $operationId,
            'X-Offline-Device' => self::DEVICE,
            'X-Offline-Farm' => (string) $farmId,
            'X-Offline-Captured-At' => now()->subHour()->toIso8601String(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function animalForm(array $overrides = []): array
    {
        return array_merge([
            'ear_tag' => 'CAMPO-00',
            'species' => 'bovine',
            'sex' => 'female',
            'identification_method' => 'visual',
            'status' => 'active',
            'acquisition_type' => 'born',
        ], array_map(fn (mixed $value): mixed => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value, $overrides));
    }
}
