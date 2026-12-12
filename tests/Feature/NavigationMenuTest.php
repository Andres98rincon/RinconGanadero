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

    public function test_related_modules_share_one_menu_entry_with_tabs_and_modules_outside_the_plan_are_hidden(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ['paddocks', 'weather']);

        $this->actingAs($administrator)->get(route('paddocks.index'))
            ->assertOk()
            ->assertSee('Mis fincas · Potreros · Clima y lluvias')
            ->assertSee('aria-label="Módulos de Fincas"', false)
            ->assertSee('class="module-tab is-active" href="'.route('paddocks.index').'"', false)
            ->assertDontSee('data-nav-hub="production"', false)
            ->assertDontSee('data-locked', false)
            ->assertSee('Módulos de pago')
            ->assertSee(route('billing.locked', ['module' => 'milk-production']), false)
            ->assertDontSee(route('billing.locked', ['module' => 'paddocks']), false);
    }

    public function test_operator_only_sees_the_field_modules(): void
    {
        $operator = $this->accountMember(AccessControl::OPERATOR_ROLE, ModuleCatalog::keys());

        $this->actingAs($operator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-hub="field"', false)
            ->assertSee('data-nav-hub="production"', false)
            ->assertSee('Potreros · Clima y lluvias')
            ->assertDontSee('data-nav-hub="business"', false)
            ->assertDontSee('data-nav-hub="reports"', false)
            ->assertDontSee('Mis fincas · ')
            ->assertDontSee('data-nav-plus', false);
    }

    public function test_administrator_sees_the_business_modules_the_operator_does_not(): void
    {
        $administrator = $this->accountMember(AccessControl::ADMIN_ROLE, ModuleCatalog::keys());

        $this->actingAs($administrator)->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-nav-hub="business"', false)
            ->assertSee('Usuarios y accesos');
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
