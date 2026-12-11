<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Animal;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\Paddock;
use App\Models\Plan;
use App\Models\ReproductiveEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Services\HerdInsightService;
use App\Services\WeeklySummaryService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PlanModuleGatingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00'));
    }

    public function test_new_modules_belong_to_the_paid_plans_only(): void
    {
        $modules = fn (string $slug): array => Plan::query()->where('slug', $slug)->firstOrFail()->moduleKeys();

        $this->assertEmpty(array_intersect(['herd-insights', 'workday', 'voice'], $modules('gratis')));
        $this->assertEqualsCanonicalizing(['herd-insights', 'workday'], array_values(array_intersect(['herd-insights', 'workday', 'voice'], $modules('profesional'))));
        $this->assertEqualsCanonicalizing(['herd-insights', 'workday', 'voice'], array_values(array_intersect(['herd-insights', 'workday', 'voice'], $modules('hacienda'))));
    }

    public function test_free_plan_gets_the_locked_page_for_alerts_workday_and_voice(): void
    {
        [$user, $farm] = $this->tenantUser('gratis');
        $animal = Animal::factory()->create(['farm_id' => $farm->id, 'status' => 'active', 'birth_date' => '2022-01-01']);

        $this->actingAs($user);
        $this->get(route('insights.index'))->assertRedirect(route('billing.locked', ['module' => 'herd-insights']));
        $this->get(route('workday.index'))->assertRedirect(route('billing.locked', ['module' => 'workday']));
        $this->get(route('voice.index'))->assertRedirect(route('billing.locked', ['module' => 'voice']));
        $this->postJson(route('voice.interpret'), ['text' => 'pesé la 214, 400 kilos'])->assertForbidden();
        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id, 'weight_kg' => 300]]])->assertForbidden();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('db-insights', false);
        $this->get(route('billing.locked', ['module' => 'voice']))->assertOk()->assertSee('Registro por voz');

        $this->assertDatabaseCount('animal_events', 0);
    }

    public function test_professional_plan_opens_alerts_and_workday_but_not_voice(): void
    {
        [$user] = $this->tenantUser('profesional');

        $this->actingAs($user);
        $this->get(route('insights.index'))->assertOk();
        $this->get(route('workday.index'))->assertOk();
        $this->get(route('voice.index'))->assertRedirect(route('billing.locked', ['module' => 'voice']));
    }

    public function test_voice_lot_weighing_saves_through_the_workday_even_without_the_workday_module(): void
    {
        [$user, $farm] = $this->tenantUser('hacienda', ['workday' => false]);
        $paddock = Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Lote 2']);
        $animal = Animal::factory()->create(['farm_id' => $farm->id, 'paddock_id' => $paddock->id, 'status' => 'active', 'birth_date' => '2022-01-01']);

        $this->actingAs($user);
        $this->get(route('workday.index'))->assertRedirect(route('billing.locked', ['module' => 'workday']));
        $this->postJson(route('workday.store'), ['event_type' => 'weighing', 'event_date' => '2026-12-10', 'rows' => [['animal_id' => $animal->id, 'weight_kg' => 300]]])->assertOk();
        $this->postJson(route('workday.store'), ['event_type' => 'vaccination', 'event_date' => '2026-12-10', 'title' => 'Vacuna', 'rows' => [['animal_id' => $animal->id]]])->assertForbidden();
    }

    public function test_voice_records_need_the_module_of_what_is_being_recorded(): void
    {
        [$user, $farm] = $this->tenantUser('hacienda', ['paddocks' => false, 'milk-production' => false]);
        Animal::factory()->create(['farm_id' => $farm->id, 'ear_tag' => '305', 'name' => 'Canela', 'sex' => 'female', 'species' => 'bovine', 'status' => 'active']);

        $this->actingAs($user);
        $this->postJson(route('voice.interpret'), ['text' => 'pesé el lote 2'])->assertOk()->assertJsonPath('status', 'locked')->assertJsonPath('upgrade_url', route('billing.locked', ['module' => 'paddocks']));
        $this->postJson(route('voice.interpret'), ['text' => 'Canela dio 10 litros'])->assertOk()->assertJsonPath('status', 'locked');
        $this->postJson(route('voice.interpret'), ['text' => 'Canela está en celo'])->assertOk()->assertJsonPath('status', 'ok');
        $this->getJson(route('voice.lot.animals', ['paddock_id' => 1]))->assertForbidden();
    }

    public function test_alerts_only_use_the_modules_of_the_plan(): void
    {
        $farm = Farm::factory()->create();
        $cow = Animal::factory()->create(['farm_id' => $farm->id, 'ear_tag' => '214', 'name' => 'Canela', 'sex' => 'female', 'species' => 'bovine', 'status' => 'active', 'reproductive_status' => 'lactating', 'birth_date' => '2021-01-01']);
        ReproductiveEvent::factory()->create(['animal_id' => $cow->id, 'event_type' => 'calving', 'event_date' => now()->subDays(112)->toDateString()]);

        foreach (range(0, 9) as $daysAgo) {
            MilkProductionRecord::factory()->create(['animal_id' => $cow->id, 'record_date' => now()->subDays($daysAgo)->toDateString(), 'morning_liters' => $daysAgo <= 2 ? 5 : 12, 'evening_liters' => 0]);
        }

        $types = fn (?array $modules): array => app(HerdInsightService::class)->forFarms([$farm->id], modules: $modules)->pluck('type')->unique()->sort()->values()->all();

        $this->assertContains('open_days', $types(null));
        $this->assertContains('milk_drop', $types(null));
        $this->assertSame(['cow_milk_drop', 'milk_drop'], $types(['herd-insights', 'milk-production']));
        $this->assertSame([], $types(['herd-insights', 'weights']));
    }

    public function test_weekly_summary_hides_the_sections_outside_the_plan(): void
    {
        [$user, $farm] = $this->tenantUser('gratis');
        $cow = Animal::factory()->create(['farm_id' => $farm->id, 'sex' => 'female', 'status' => 'active', 'birth_date' => '2021-01-01']);
        MilkProductionRecord::factory()->create(['animal_id' => $cow->id, 'record_date' => '2026-12-02', 'morning_liters' => 10, 'evening_liters' => 0]);
        $cow->events()->create(['event_type' => 'weighing', 'title' => 'Pesaje', 'event_date' => '2026-12-03', 'weight_kg' => 400]);

        $this->actingAs($user)->get(route('weekly-summary.show'))
            ->assertOk()
            ->assertSee('Pesajes')
            ->assertDontSee('Alertas vigentes')
            ->assertDontSee('L/día')
            ->assertDontSee('Preñeces confirmadas');

        $summary = app(WeeklySummaryService::class)->build([$farm->id], WeeklySummaryService::lastWeekStart(), ['weights']);
        $this->assertSame(0.0, $summary['milk']['total']);
        $this->assertStringNotContainsString('Leche', app(WeeklySummaryService::class)->whatsappText($summary, 'https://example.test'));
    }

    /**
     * @param  array<string, bool>  $overrides
     * @return array{0: User, 1: Farm}
     */
    private function tenantUser(string $planSlug, array $overrides = []): array
    {
        $tenant = Tenant::factory()->create(['plan_id' => Plan::query()->where('slug', $planSlug)->value('id')]);

        if ($overrides !== []) {
            $tenant->syncModuleOverrides($overrides);
        }

        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        $user->assignRole(Role::findByName(AccessControl::ADMIN_ROLE, 'web'));
        $farm = Farm::factory()->create(['tenant_id' => $tenant->id]);
        $user->farms()->attach($farm);

        return [$user, $farm];
    }
}
