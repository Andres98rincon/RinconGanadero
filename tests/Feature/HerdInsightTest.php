<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\Paddock;
use App\Models\ReproductiveEvent;
use App\Models\User;
use App\Services\HerdInsightService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class HerdInsightTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10'));
        $this->farm = Farm::factory()->create();
    }

    public function test_cow_open_more_than_ninety_days_after_calving_is_detected(): void
    {
        $canela = $this->cow(['ear_tag' => '214', 'name' => 'Canela', 'reproductive_status' => 'lactating']);
        $this->reproductive($canela, 'calving', 112);
        $pregnantAgain = $this->cow(['reproductive_status' => 'pregnant']);
        $this->reproductive($pregnantAgain, 'calving', 140);
        $recentlyCalved = $this->cow(['reproductive_status' => 'lactating']);
        $this->reproductive($recentlyCalved, 'calving', 40);

        $insight = $this->insights()->firstWhere('type', 'open_days');

        $this->assertSame('214 Canela lleva 112 días sin preñez', $insight['title']);
        $this->assertSame('medium', $insight['severity']);
        $this->assertCount(1, $this->insights()->where('type', 'open_days'));
    }

    public function test_long_open_cow_without_confirmed_pregnancy_after_a_negative_diagnosis_is_urgent(): void
    {
        $cow = $this->cow(['reproductive_status' => 'open']);
        $this->reproductive($cow, 'calving', 170);
        $this->reproductive($cow, 'pregnancy_diagnosis', 30, ['diagnosis_result' => 'empty']);

        $this->assertSame('high', $this->insights()->firstWhere('type', 'open_days')['severity']);
    }

    public function test_service_without_diagnosis_late_heifer_and_overdue_calving_are_detected(): void
    {
        $served = $this->cow(['ear_tag' => 'S-1', 'reproductive_status' => 'served']);
        $this->reproductive($served, 'artificial_insemination', 75);
        $this->cow(['ear_tag' => 'N-1', 'birth_date' => '2024-01-01', 'reproductive_status' => null]);
        $this->cow(['ear_tag' => 'N-2', 'birth_date' => '2025-06-01', 'reproductive_status' => null]);
        $this->cow(['ear_tag' => 'P-1', 'name' => null, 'reproductive_status' => 'pregnant', 'expected_calving_date' => '2026-11-20']);

        $insights = $this->insights();

        $this->assertStringContainsString('S-1', $insights->firstWhere('type', 'unconfirmed_service')['title']);
        $this->assertSame(['N-1'], $insights->where('type', 'late_heifer')->map(fn (array $insight): string => strtok($insight['title'], ' '))->values()->all());
        $this->assertSame('P-1: el parto se pasó 20 días', $insights->firstWhere('type', 'overdue_calving')['title']);
        $this->assertSame('high', $insights->first()['severity']);
    }

    public function test_lot_gaining_less_weight_than_the_previous_period_and_weight_loss_are_detected(): void
    {
        $paddock = Paddock::factory()->create(['farm_id' => $this->farm->id, 'name' => 'Potrero 2']);

        foreach (range(1, 3) as $index) {
            $steer = $this->animal(['sex' => 'male', 'paddock_id' => $paddock->id]);
            $this->weigh($steer, 70, 300);
            $this->weigh($steer, 40, 324);
            $this->weigh($steer, 10, 330);
        }

        $thin = $this->animal(['ear_tag' => '777', 'name' => 'Flaca', 'sex' => 'male']);
        $this->weigh($thin, 35, 410);
        $this->weigh($thin, 5, 388);

        $insights = $this->insights();
        $lot = $insights->firstWhere('type', 'lot_weight_gain');

        $this->assertSame('El lote Potrero 2 ganó 75 % menos peso', $lot['title']);
        $this->assertStringContainsString('0,20 kg/día, frente a 0,80 kg/día', $lot['body']);
        $this->assertSame('high', $lot['severity']);
        $this->assertSame('777 Flaca perdió 22 kg', $insights->firstWhere('type', 'weight_loss')['title']);
    }

    public function test_lot_needs_enough_animals_before_comparing(): void
    {
        $paddock = Paddock::factory()->create(['farm_id' => $this->farm->id]);
        $steer = $this->animal(['sex' => 'male', 'paddock_id' => $paddock->id]);
        $this->weigh($steer, 70, 300);
        $this->weigh($steer, 40, 324);
        $this->weigh($steer, 10, 325);

        $this->assertNull($this->insights()->firstWhere('type', 'lot_weight_gain'));
    }

    public function test_milk_drop_of_the_farm_and_of_a_single_cow_are_detected(): void
    {
        $lucera = $this->cow(['ear_tag' => '101', 'name' => 'Lucera']);
        $steady = $this->cow();

        foreach (range(0, 9) as $daysAgo) {
            $recent = $daysAgo <= 2;
            $this->milk($lucera, $daysAgo, $recent ? 6 : 12);
            $this->milk($steady, $daysAgo, 10);
        }

        $insights = $this->insights();

        $this->assertSame('La producción de leche bajó 27 % en 3 días', $insights->firstWhere('type', 'milk_drop')['title']);
        $this->assertSame('high', $insights->firstWhere('type', 'milk_drop')['severity']);
        $this->assertSame('101 Lucera bajó de 12,0 a 6,0 L/día', $insights->firstWhere('type', 'cow_milk_drop')['title']);
        $this->assertCount(1, $insights->where('type', 'cow_milk_drop'));
    }

    public function test_alerts_page_and_dashboard_show_the_detected_problems(): void
    {
        $canela = $this->cow(['ear_tag' => '214', 'name' => 'Canela', 'reproductive_status' => 'lactating']);
        $this->reproductive($canela, 'calving', 112);

        $this->get(route('insights.index'))->assertOk()->assertSee('214 Canela lleva 112 días sin preñez');
        $this->get(route('insights.index', ['group' => 'Leche']))->assertOk()->assertSee('Todo en orden', false)->assertDontSee('Canela lleva');
        $this->get(route('dashboard'))->assertOk()->assertSee('Alertas del hato')->assertSee('214 Canela lleva 112 días sin preñez');
    }

    public function test_administrator_only_sees_alerts_of_the_assigned_farms(): void
    {
        $canela = $this->cow(['ear_tag' => '214', 'name' => 'Canela']);
        $this->reproductive($canela, 'calving', 112);
        $otherFarm = Farm::factory()->create();
        $stranger = Animal::factory()->create(['farm_id' => $otherFarm->id, 'ear_tag' => '999', 'name' => 'Ajena', 'sex' => 'female', 'reproductive_status' => 'lactating']);
        $this->reproductive($stranger, 'calving', 120);
        $administrator = User::factory()->create();
        $administrator->assignRole('administrador');
        $administrator->farms()->attach($this->farm);

        $this->actingAs($administrator)->get(route('insights.index'))->assertOk()->assertSee('214 Canela')->assertDontSee('999 Ajena');
        $this->get(route('insights.index', ['farm_id' => $otherFarm->id]))->assertSessionHasErrors('farm_id');
        $this->get(route('weekly-summary.show'))->assertOk();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function insights(): Collection
    {
        return app(HerdInsightService::class)->forFarms([$this->farm->id]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function animal(array $attributes = []): Animal
    {
        return Animal::factory()->create(['farm_id' => $this->farm->id, 'birth_date' => '2022-01-01', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function cow(array $attributes = []): Animal
    {
        return $this->animal(['sex' => 'female', 'reproductive_status' => 'lactating', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function reproductive(Animal $animal, string $type, int $daysAgo, array $attributes = []): void
    {
        ReproductiveEvent::factory()->create(['animal_id' => $animal->id, 'event_type' => $type, 'event_date' => now()->subDays($daysAgo)->toDateString(), ...$attributes]);
    }

    private function weigh(Animal $animal, int $daysAgo, float $kilograms): void
    {
        $animal->events()->create(['event_type' => 'weighing', 'title' => 'Pesaje', 'event_date' => now()->subDays($daysAgo)->toDateString(), 'weight_kg' => $kilograms]);
    }

    private function milk(Animal $cow, int $daysAgo, float $liters): void
    {
        MilkProductionRecord::factory()->create(['animal_id' => $cow->id, 'record_date' => now()->subDays($daysAgo)->toDateString(), 'morning_liters' => $liters, 'evening_liters' => 0]);
    }
}
