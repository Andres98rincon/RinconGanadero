<?php

namespace Tests\Feature;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\MilkProductionRecord;
use App\Models\ReproductiveEvent;
use App\Models\User;
use App\Notifications\WeeklySummaryNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class WeeklySummaryTest extends TestCase
{
    use RefreshDatabase;

    private Farm $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 07:00'));
        $this->farm = Farm::factory()->create(['name' => 'La Esperanza']);
        $cow = Animal::factory()->create(['farm_id' => $this->farm->id, 'sex' => 'female']);

        Animal::factory()->create(['farm_id' => $this->farm->id, 'sex' => 'female', 'birth_date' => '2026-12-09']);
        Animal::factory()->create(['farm_id' => $this->farm->id, 'sex' => 'male', 'birth_date' => '2026-12-08']);
        Animal::factory()->create(['farm_id' => $this->farm->id, 'sex' => 'male', 'birth_date' => '2026-12-01']);
        ReproductiveEvent::factory()->create(['animal_id' => $cow->id, 'event_type' => 'calving', 'event_date' => '2026-12-09']);
        $cow->events()->create(['event_type' => 'weighing', 'title' => 'Pesaje', 'event_date' => '2026-12-10', 'weight_kg' => 420]);

        foreach (CarbonImmutable::parse('2026-11-30')->daysUntil('2026-12-14') as $day) {
            $liters = $day->lessThan(CarbonImmutable::parse('2026-12-07')) ? 10 : 11;
            MilkProductionRecord::factory()->create(['animal_id' => $cow->id, 'record_date' => $day->toDateString(), 'morning_liters' => $liters, 'evening_liters' => 0]);
        }
    }

    public function test_summary_page_shows_last_week_and_builds_the_whatsapp_message(): void
    {
        $response = $this->get(route('weekly-summary.show'))->assertOk()->assertSee('Del 7 de diciembre al 13 de diciembre');

        $summary = $response->viewData('summary');
        $this->assertSame(['total' => 2, 'females' => 1, 'males' => 1], $summary['births']);
        $this->assertSame(1, $summary['calvings']);
        $this->assertSame(1, $summary['weighings']['count']);
        $this->assertEquals(77.0, $summary['milk']['total']);
        $this->assertEquals(10.0, $summary['milk']['change']);

        $text = $response->viewData('whatsappText');
        $this->assertStringContainsString('*Resumen semanal — La Esperanza*', $text);
        $this->assertStringContainsString('🥛 *Leche:* 77,0 L · 11,0 L/día (▲ +10,0 % vs. semana anterior)', $text);
        $response->assertSee('https://wa.me/?text='.rawurlencode($text), false);
    }

    public function test_previous_weeks_can_be_browsed_but_not_future_ones(): void
    {
        $response = $this->get(route('weekly-summary.show', ['week' => '2026-12-01']))->assertOk()->assertSee('Del 30 de noviembre al 6 de diciembre');
        $this->assertSame(1, $response->viewData('summary')['births']['total']);

        $this->get(route('weekly-summary.show', ['week' => '2027-01-04']))->assertSessionHasErrors('week');
    }

    public function test_monday_command_sends_the_summary_once_and_skips_empty_weeks(): void
    {
        Notification::fake();
        $platformOwner = auth()->user();
        $owner = User::factory()->create();
        $owner->assignRole('administrador');
        $owner->farms()->attach($this->farm);
        $emptyFarm = Farm::factory()->create();
        $quietUser = User::factory()->create();
        $quietUser->assignRole('administrador');
        $quietUser->farms()->attach($emptyFarm);

        $this->artisan('summary:send-weekly')->assertSuccessful();
        $this->artisan('summary:send-weekly')->assertSuccessful();

        Notification::assertSentToTimes($owner, WeeklySummaryNotification::class, 1);
        Notification::assertNotSentTo($quietUser, WeeklySummaryNotification::class);
        Notification::assertNotSentTo($platformOwner, WeeklySummaryNotification::class);
        Notification::assertSentTo($owner, WeeklySummaryNotification::class, function (WeeklySummaryNotification $notification) use ($owner): bool {
            return str_contains($notification->toMail($owner)->render(), 'wa.me')
                && $notification->toArray($owner)['kind'] === 'summary';
        });
    }
}
