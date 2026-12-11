<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WorkdayTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
        $this->farm = Farm::factory()->create();
    }

    public function test_workday_page_lists_the_active_animals_and_the_allowed_tasks(): void
    {
        $this->animal(['ear_tag' => 'HT-0214', 'name' => 'Lucera']);
        $this->animal(['ear_tag' => 'HT-0999', 'status' => 'sold']);

        $this->get(route('workday.index'))
            ->assertOk()
            ->assertSee('Modo jornada')
            ->assertSee('Leer chapeta con la cámara')
            ->assertSee('"tag":"HT-0214"', false)
            ->assertDontSee('HT-0999')
            ->assertSee('Vacunación');
    }

    public function test_vaccination_workday_records_one_event_per_animal_with_booster_date(): void
    {
        $first = $this->animal();
        $second = $this->animal();
        $workdayId = (string) Str::uuid();
        $payload = [
            'workday_id' => $workdayId,
            'event_type' => 'vaccination',
            'event_date' => '2026-12-10',
            'title' => 'Vacuna contra aftosa',
            'cost' => 3500,
            'due_date' => '2027-06-10',
            'rows' => [['animal_id' => $first->id], ['animal_id' => $second->id]],
        ];

        $this->postJson(route('workday.store'), $payload)->assertOk()->assertJsonPath('message', 'Guardamos «Vacuna contra aftosa» en 2 animales.');
        $this->postJson(route('workday.store'), $payload)->assertOk();

        $this->assertDatabaseCount('animal_events', 2);
        $this->assertDatabaseHas('animal_events', ['animal_id' => $second->id, 'event_type' => 'vaccination', 'title' => 'Vacuna contra aftosa', 'cost' => 3500]);
        $this->assertSame('2027-06-10', $first->events()->firstOrFail()->due_date->toDateString());
    }

    public function test_weighing_workday_requires_each_weight_and_updates_the_current_weight(): void
    {
        $animal = $this->animal(['current_weight_kg' => 300]);

        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rows.0.weight_kg');

        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id, 'weight_kg' => 318.5]]])
            ->assertOk()
            ->assertJsonPath('message', 'Guardamos 1 pesaje.');

        $this->assertEquals(318.5, $animal->fresh()->current_weight_kg);
    }

    public function test_workday_rejects_invalid_setup_and_saves_nothing(): void
    {
        $animal = $this->animal();
        $sold = $this->animal(['status' => 'sold']);

        $this->postJson(route('workday.store'), ['event_type' => 'vaccination', 'event_date' => '2026-12-11', 'due_date' => '2026-12-01', 'rows' => [['animal_id' => $animal->id], ['animal_id' => $animal->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['event_date', 'due_date', 'rows.0.animal_id']);
        $this->postJson(route('workday.store'), ['event_type' => 'deworming', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id], ['animal_id' => $sold->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rows.1.animal_id');
        $this->postJson(route('workday.store'), ['event_type' => 'calving', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('event_type');

        $this->assertDatabaseCount('animal_events', 0);
    }

    public function test_user_cannot_record_on_animals_of_other_farms_or_without_permission(): void
    {
        $stranger = Animal::factory()->create(['farm_id' => Farm::factory()->create()->id, 'status' => 'active']);
        $mine = $this->animal();
        $administrator = User::factory()->create();
        $administrator->assignRole('administrador');
        $administrator->farms()->attach($this->farm);

        $this->actingAs($administrator)
            ->postJson(route('workday.store'), ['event_type' => 'vaccination', 'event_date' => '2026-12-10', 'title' => 'Vacuna', 'rows' => [['animal_id' => $stranger->id]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rows.0.animal_id');

        $viewer = User::factory()->create();
        $viewer->givePermissionTo('animals.view');
        $viewer->farms()->attach($this->farm);

        $this->actingAs($viewer)
            ->postJson(route('workday.store'), ['event_type' => 'vaccination', 'event_date' => '2026-12-10', 'title' => 'Vacuna', 'rows' => [['animal_id' => $mine->id]]])
            ->assertForbidden();
        $this->get(route('workday.index'))->assertOk()->assertSee('no tiene permiso');
    }

    public function test_weighing_is_not_offered_when_the_plan_lacks_the_weights_module(): void
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::query()->where('slug', 'gratis')->value('id')]);
        $tenant->syncModuleOverrides(['weights' => false, 'workday' => true]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $this->farm->forceFill(['tenant_id' => $tenant->id])->save();
        $user->farms()->attach($this->farm);
        $animal = $this->animal();

        $this->actingAs($user)->get(route('workday.index'))->assertOk()->assertDontSee('name="event_type" value="weighing"', false)->assertSee('name="event_type" value="vaccination"', false);
        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id, 'weight_kg' => 300]]])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function animal(array $attributes = []): Animal
    {
        return Animal::factory()->create(['farm_id' => $this->farm->id, 'status' => 'active', 'birth_date' => '2022-01-01', ...$attributes]);
    }
}
