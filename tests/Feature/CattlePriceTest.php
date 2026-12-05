<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\CattlePrice;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CattlePriceTest extends TestCase
{
    use RefreshDatabase;

    public function test_daily_prices_are_saved_per_zone_and_updated_on_the_same_day(): void
    {
        $this->post(route('cattle-prices.store'), [
            'zone' => 'meta',
            'recorded_on' => today()->toDateString(),
            'source' => 'Subasta de prueba',
            'prices' => [
                'novillo_gordo' => ['price_per_kg' => '9800'],
                'vaca_parida' => ['price_per_head' => '4200000'],
                'ternero' => ['price_per_kg' => ''],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect(route('cattle-prices.index', ['zone' => 'meta']));

        $this->assertSame(2, CattlePrice::query()->count());

        $this->post(route('cattle-prices.store'), [
            'zone' => 'meta',
            'recorded_on' => today()->toDateString(),
            'prices' => ['novillo_gordo' => ['price_per_kg' => '10100'], 'vaca_parida' => ['price_per_head' => '']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, CattlePrice::query()->count());
        $this->assertSame('10100.00', CattlePrice::query()->sole()->price_per_kg);
    }

    public function test_at_least_one_price_is_required_and_categories_are_restricted(): void
    {
        $this->post(route('cattle-prices.store'), [
            'zone' => 'meta',
            'recorded_on' => today()->toDateString(),
            'prices' => ['novillo_gordo' => ['price_per_kg' => '']],
        ])->assertSessionHasErrors('prices');

        $this->post(route('cattle-prices.store'), [
            'zone' => 'atlantida',
            'recorded_on' => today()->toDateString(),
            'prices' => ['caballo' => ['price_per_kg' => '5000']],
        ])->assertSessionHasErrors(['zone', 'prices']);

        $this->assertSame(0, CattlePrice::query()->count());
    }

    public function test_the_board_compares_the_latest_price_with_previous_days(): void
    {
        CattlePrice::factory()->create(['zone' => 'meta', 'category' => 'novillo_gordo', 'recorded_on' => today()->subDays(8)->toDateString(), 'price_per_kg' => 9000]);
        CattlePrice::factory()->create(['zone' => 'meta', 'category' => 'novillo_gordo', 'recorded_on' => today()->subDay()->toDateString(), 'price_per_kg' => 9500]);
        CattlePrice::factory()->create(['zone' => 'meta', 'category' => 'novillo_gordo', 'recorded_on' => today()->toDateString(), 'price_per_kg' => 9690, 'source' => 'Subasta Llanos']);
        CattlePrice::factory()->create(['zone' => 'cundinamarca', 'category' => 'novillo_gordo', 'recorded_on' => today()->toDateString(), 'price_per_kg' => 9900]);

        $this->get(route('cattle-prices.index', ['zone' => 'meta', 'category' => 'novillo_gordo']))
            ->assertOk()
            ->assertSee('$9.690')
            ->assertSee('+2,0 %')
            ->assertSee('+7,7 %')
            ->assertSee('Meta (Llanos) está al día')
            ->assertSee('Cundinamarca')
            ->assertSee('$9.900');

        $this->getJson(route('cattle-prices.data', ['zone' => 'meta']))
            ->assertOk()
            ->assertJsonPath('zone.key', 'meta')
            ->assertJsonPath('last_update', today()->toDateString())
            ->assertJsonPath('categories.3.key', 'novillo_gordo')
            ->assertJsonPath('categories.3.latest.price', 9690)
            ->assertJsonPath('categories.3.previous.price', 9500)
            ->assertJsonPath('categories.3.change_pct', 2)
            ->assertJsonCount(3, 'categories.3.history');
    }

    public function test_a_zone_without_prices_today_is_marked_as_outdated(): void
    {
        CattlePrice::factory()->create(['zone' => 'cundinamarca', 'category' => 'vaca_descarte', 'recorded_on' => today()->subDays(3)->toDateString(), 'price_per_kg' => 6900]);

        $this->get(route('cattle-prices.index', ['zone' => 'cundinamarca']))
            ->assertOk()
            ->assertSee('no se han actualizado hoy');
    }

    public function test_an_operator_can_consult_prices_but_cannot_record_them(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $operator = User::factory()->create();
        $operator->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $this->actingAs($operator);

        $this->get(route('cattle-prices.index'))->assertOk()->assertDontSee('Registrar precios de hoy');
        $this->get(route('cattle-prices.create'))->assertForbidden();
        $this->post(route('cattle-prices.store'), [])->assertForbidden();
    }
}
