<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FarmAccessIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_open_an_animal_or_farm_from_an_unassigned_farm(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create();
        $otherFarm = Farm::factory()->create();
        $animal = Animal::factory()->create(['farm_id' => $otherFarm->id]);
        $user = User::factory()->create();
        $user->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $user->farms()->attach($farm);
        $this->actingAs($user);

        $this->get(route('animals.show', $animal))->assertNotFound();
        $this->get(route('farms.show', $otherFarm))->assertNotFound();
    }

    public function test_user_cannot_create_an_animal_in_an_unassigned_farm(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create();
        $otherFarm = Farm::factory()->create();
        $user = User::factory()->create();
        $user->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $user->farms()->attach($farm);
        $this->actingAs($user);

        $this->post(route('animals.store'), [
            'ear_tag' => 'FORBIDDEN-001',
            'species' => 'bovine',
            'sex' => 'female',
            'identification_method' => 'visual',
            'farm_id' => $otherFarm->id,
            'status' => 'active',
            'acquisition_type' => 'born',
        ])->assertSessionHasErrors('farm_id');

        $this->assertDatabaseMissing('animals', ['ear_tag' => 'FORBIDDEN-001']);
    }

    public function test_administrator_cannot_assign_a_user_to_an_unassigned_farm(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create();
        $otherFarm = Farm::factory()->create();
        $administrator = User::factory()->create();
        $administrator->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $administrator->farms()->attach($farm);
        $operatorRole = Role::findByName(AccessControl::OPERATOR_ROLE, 'web');
        $this->actingAs($administrator);

        $this->post(route('admin.users.store'), [
            'name' => 'Usuario de otra finca',
            'email' => 'other-farm-user@example.test',
            'password' => 'ValidPassword123',
            'password_confirmation' => 'ValidPassword123',
            'roles' => [$operatorRole->id],
            'farm_ids' => [$otherFarm->id],
        ])->assertSessionHasErrors('farm_ids.0');

        $this->assertDatabaseMissing('users', ['email' => 'other-farm-user@example.test']);
    }

    public function test_dashboard_and_inventory_report_only_include_assigned_farms(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create();
        $otherFarm = Farm::factory()->create();
        Animal::factory()->create(['farm_id' => $farm->id, 'ear_tag' => 'VISIBLE-001']);
        Animal::factory()->create(['farm_id' => $otherFarm->id, 'ear_tag' => 'HIDDEN-001']);
        $user = User::factory()->create();
        $user->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $user->farms()->attach($farm);
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee($farm->name)
            ->assertDontSee($otherFarm->name);

        $this->get(route('reports.index', ['report' => 'inventory']))
            ->assertOk()
            ->assertSee('VISIBLE-001')
            ->assertDontSee('HIDDEN-001');
    }

    public function test_ear_tags_and_farm_codes_only_repeat_across_different_accounts(): void
    {
        $this->seed(RolePermissionSeeder::class);
        [$firstAdmin, $firstFarm] = $this->accountAdmin();
        [$secondAdmin, $secondFarm] = $this->accountAdmin();
        Animal::factory()->create(['farm_id' => $firstFarm->id, 'ear_tag' => '214']);
        $newAnimal = fn (Farm $farm): array => [
            'ear_tag' => '214',
            'species' => 'bovine',
            'sex' => 'female',
            'identification_method' => 'visual',
            'farm_id' => $farm->id,
            'status' => 'active',
            'acquisition_type' => 'born',
        ];

        $this->actingAs($secondAdmin)->post(route('animals.store'), $newAnimal($secondFarm))->assertSessionHasNoErrors();
        $this->actingAs($firstAdmin)->post(route('animals.store'), $newAnimal($firstFarm))
            ->assertSessionHasErrors(['ear_tag' => 'Ya hay un animal con este número de arete.']);
        $this->assertSame(2, Animal::query()->withoutGlobalScopes()->where('ear_tag', '214')->count());

        $this->actingAs($secondAdmin)->post(route('farms.store'), ['code' => $firstFarm->code, 'name' => 'La Otra', 'status' => 'active'])
            ->assertSessionHasNoErrors();
        $this->actingAs($firstAdmin)->post(route('farms.store'), ['code' => $firstFarm->code, 'name' => 'Repetida', 'status' => 'active'])
            ->assertSessionHasErrors('code');
    }

    /**
     * @return array{0: User, 1: Farm}
     */
    private function accountAdmin(): array
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::query()->where('slug', 'hacienda')->value('id')]);
        $admin = User::factory()->create(['tenant_id' => $tenant->id]);
        $admin->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $farm = Farm::factory()->create(['tenant_id' => $tenant->id]);
        $admin->farms()->attach($farm);

        return [$admin, $farm];
    }
}
