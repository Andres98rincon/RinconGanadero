<?php

namespace Tests\Unit;

use App\Models\Animal;
use App\Models\Farm;
use App\Models\NotificationPreference;
use App\Models\ReproductiveEvent;
use App\Services\LivestockNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LivestockNotificationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispatches_an_upcoming_event_once_and_persists_the_farm_context(): void
    {
        $this->freezeTime();
        $user = auth()->user();
        $farm = Farm::factory()->create(['name' => 'Finca de prueba']);
        $user->farms()->attach($farm);
        $animal = Animal::factory()->create(['farm_id' => $farm->id, 'ear_tag' => 'NOT-001', 'sex' => 'male']);
        $animal->events()->create([
            'event_type' => 'vaccination',
            'event_date' => today()->toDateString(),
            'due_date' => today()->addDay()->toDateString(),
            'title' => 'Vacuna de prueba',
        ]);
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => true, 'lead_days' => 3]);

        $service = app(LivestockNotificationService::class);

        $this->assertSame(1, $service->dispatchUpcoming());
        $this->assertSame(0, $service->dispatchUpcoming());
        $this->assertDatabaseHas('notification_deliveries', ['user_id' => $user->id, 'farm_id' => $farm->id]);
        $this->assertCount(1, $user->fresh()->notifications);
        $this->assertSame('Vacuna de prueba', $user->fresh()->notifications->first()->data['title']);
    }

    public function test_data_insight_is_notified_once_per_period_instead_of_every_day(): void
    {
        $this->travelTo(now()->startOfDay());
        $user = auth()->user();
        $farm = Farm::factory()->create();
        $user->farms()->attach($farm);
        $cow = Animal::factory()->create(['farm_id' => $farm->id, 'ear_tag' => '214', 'name' => 'Canela', 'sex' => 'female', 'reproductive_status' => 'lactating']);
        ReproductiveEvent::factory()->create(['animal_id' => $cow->id, 'event_type' => 'calving', 'event_date' => today()->subDays(100)->toDateString()]);
        $cow->forceFill(['reproductive_status' => 'lactating'])->save();
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => true, 'lead_days' => 1]);
        $service = app(LivestockNotificationService::class);

        $this->assertSame(1, $service->dispatchUpcoming());
        $this->assertSame('214 Canela lleva 100 días sin preñez', $user->fresh()->notifications->first()->data['title']);
        $this->assertSame('insight', $user->fresh()->notifications->first()->data['kind']);

        $this->travel(1)->days();
        $this->assertSame(0, app(LivestockNotificationService::class)->dispatchUpcoming());

        $this->travel(30)->days();
        $this->assertSame(1, app(LivestockNotificationService::class)->dispatchUpcoming());
    }

    public function test_disabled_preferences_prevent_dispatch(): void
    {
        $user = auth()->user();
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => false, 'lead_days' => 7]);

        $this->assertSame(0, app(LivestockNotificationService::class)->dispatchUpcoming());
        $this->assertDatabaseCount('notification_deliveries', 0);
    }
}
