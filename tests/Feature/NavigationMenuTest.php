<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\ModuleCatalog;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NavigationMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_each_module_has_its_own_menu_entry_and_paid_modules_go_to_the_plus_section(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ['paddocks', 'weather']);

        $this->actingAs($administrator)->get(route('paddocks.index'))
            ->assertOk()
            ->assertSee('data-nav-hub="farms"', false)
            ->assertSee('data-nav-hub="paddocks"', false)
            ->assertSee('data-nav-hub="weather"', false)
            ->assertDontSee('data-module-tabs', false)
            ->assertDontSee('data-nav-hub="milk-production"', false)
            ->assertSeeInOrder(['Instalar aplicación', 'PLUS', 'Módulos de pago'])
            ->assertSee(route('billing.locked', ['module' => 'milk-production']), false)
            ->assertDontSee(route('billing.locked', ['module' => 'paddocks']), false);
    }

    public function test_nearly_identical_modules_share_one_entry_with_tabs(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ModuleCatalog::keys());

        $this->actingAs($administrator)->get(route('weights.estimate'))
            ->assertOk()
            ->assertSee('Pesajes · Pesar con cinta')
            ->assertSee('class="module-tab is-active" href="'.route('weights.estimate').'"', false)
            ->assertSee('class="module-tab " href="'.route('weights.index').'"', false);
    }

    public function test_shared_entry_takes_the_name_of_its_only_visible_module(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ['weight-estimator']);

        $this->actingAs($administrator)->get(route('weights.estimate'))
            ->assertOk()
            ->assertSee('Pesar con cinta')
            ->assertDontSee('Pesajes · Pesar con cinta')
            ->assertDontSee('data-module-tabs', false);
    }

    public function test_operator_only_sees_the_field_modules(): void
    {
        $operator = $this->accountMember(AccessControl::OPERATOR_ROLE, ModuleCatalog::keys());

        $this->actingAs($operator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-hub="workday"', false)
            ->assertSee('data-nav-hub="milk-production"', false)
            ->assertSee('data-nav-hub="paddocks"', false)
            ->assertDontSee('data-nav-hub="finance"', false)
            ->assertDontSee('data-nav-hub="reports"', false)
            ->assertDontSee('data-nav-hub="farms"', false)
            ->assertDontSee('data-nav-plus', false);
    }

    public function test_administrator_sees_the_business_modules_the_operator_does_not(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ModuleCatalog::keys());

        $this->actingAs($administrator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-hub="finance"', false)
            ->assertSee('data-nav-hub="animal-movements"', false)
            ->assertSee('data-nav-hub="access"', false);
    }

    /**
     * @param  list<string>  $modules
     */
    private function accountMember(string $role, array $modules): User
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::factory()->withModules($modules)]);
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName($role, 'web'));
        $user->farms()->attach(Farm::factory()->create(['tenant_id' => $tenant->id]));

        return $user;
    }
}
