<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Models\WeatherReading;
use App\Services\LivestockNotificationService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WeatherModuleTest extends TestCase
{
    use RefreshDatabase;

    private const FORECAST_URL = 'api.open-meteo.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->travelTo('2026-06-10 10:00:00');
    }

    public function test_weather_page_shows_forecast_and_heavy_rain_alert_and_records_the_current_reading(): void
    {
        $farm = Farm::factory()->create(['name' => 'Finca La Lluvia', 'latitude' => 8.75, 'longitude' => -75.88]);
        Http::fake([self::FORECAST_URL => Http::response($this->forecastPayload(tomorrowRain: 42.5, tomorrowProbability: 90))]);

        $this->get(route('weather.index', ['farm_id' => $farm->id]))
            ->assertOk()
            ->assertSee('Finca La Lluvia')
            ->assertSee('27,4 °C')
            ->assertSee('Lluvia fuerte mañana')
            ->assertSee('Se esperan 42,5 mm (90 % de probabilidad)')
            ->assertSee('Bebederos');

        Http::assertSent(fn (Request $request): bool => $request['latitude'] == 8.75 && $request['longitude'] == -75.88 && $request['timezone'] === 'auto');
        $this->assertDatabaseHas('weather_readings', [
            'farm_id' => $farm->id,
            'source' => WeatherReading::SOURCE_FORECAST_SERVICE,
            'temperature_c' => 27.4,
            'relative_humidity' => 81,
        ]);
    }

    public function test_forecast_is_cached_between_visits(): void
    {
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        Http::fake([self::FORECAST_URL => Http::response($this->forecastPayload())]);

        $this->get(route('weather.index', ['farm_id' => $farm->id]))->assertOk();
        $this->get(route('weather.index', ['farm_id' => $farm->id]))->assertOk();

        Http::assertSentCount(1);
    }

    public function test_farm_without_coordinates_asks_for_its_location_without_calling_the_service(): void
    {
        $farm = Farm::factory()->create(['name' => 'Finca Sin Mapa']);
        Http::fake();

        $this->get(route('weather.index', ['farm_id' => $farm->id]))
            ->assertOk()
            ->assertSee('Finca Sin Mapa todavía no tiene ubicación')
            ->assertSee(route('farms.edit', $farm), false);

        Http::assertNothingSent();
    }

    public function test_service_failure_shows_a_notice_instead_of_an_error(): void
    {
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        Http::fake([self::FORECAST_URL => Http::response(['error' => true], 500)]);

        $this->get(route('weather.index', ['farm_id' => $farm->id]))
            ->assertOk()
            ->assertSee('No pudimos consultar el pronóstico en este momento.');

        $this->assertDatabaseCount('weather_readings', 0);
    }

    public function test_service_failure_is_not_retried_on_every_visit(): void
    {
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        Http::fake([self::FORECAST_URL => Http::response(['error' => true], 500)]);

        $this->get(route('weather.index', ['farm_id' => $farm->id]))->assertOk();
        $sentAfterFirstVisit = count(Http::recorded());
        $this->get(route('weather.index', ['farm_id' => $farm->id]))->assertOk();

        $this->assertSame($sentAfterFirstVisit, count(Http::recorded()));
    }

    public function test_manual_reading_is_stored_with_its_author(): void
    {
        $farm = Farm::factory()->create();

        $this->post(route('weather.readings.store'), [
            'farm_id' => $farm->id,
            'observed_at' => '2026-06-10 07:30',
            'temperature_c' => 24.6,
            'relative_humidity' => 88,
            'precipitation_mm' => 3.2,
            'notes' => 'Termómetro del establo',
        ])->assertRedirect(route('weather.index', ['farm_id' => $farm->id]).'#registro-clima');

        $this->assertDatabaseHas('weather_readings', [
            'farm_id' => $farm->id,
            'source' => WeatherReading::SOURCE_MANUAL,
            'temperature_c' => 24.6,
            'relative_humidity' => 88,
            'recorded_by' => auth()->id(),
        ]);
    }

    public function test_manual_reading_rejects_future_dates_and_impossible_humidity(): void
    {
        $farm = Farm::factory()->create();

        $this->post(route('weather.readings.store'), [
            'farm_id' => $farm->id,
            'observed_at' => '2026-06-11 08:00',
            'temperature_c' => 24,
            'relative_humidity' => 120,
        ])->assertSessionHasErrors(['observed_at', 'relative_humidity']);

        $this->assertDatabaseCount('weather_readings', 0);
    }

    public function test_operator_cannot_record_or_view_weather_of_an_unassigned_farm(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create(['name' => 'Finca Asignada']);
        $otherFarm = Farm::factory()->create(['name' => 'Finca Ajena']);
        $operator = User::factory()->create()->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $operator->farms()->attach($farm);
        $this->actingAs($operator);
        Http::fake();

        $this->get(route('weather.index', ['farm_id' => $otherFarm->id]))
            ->assertOk()
            ->assertSee('Finca Asignada')
            ->assertDontSee('Finca Ajena');

        $this->post(route('weather.readings.store'), [
            'farm_id' => $otherFarm->id,
            'observed_at' => '2026-06-10 08:00',
            'temperature_c' => 25,
        ])->assertSessionHasErrors('farm_id');

        $this->assertDatabaseCount('weather_readings', 0);
    }

    public function test_heavy_rain_is_notified_once_to_users_of_the_farm(): void
    {
        $user = auth()->user();
        $farm = Farm::factory()->create(['name' => 'Finca Aguacero', 'latitude' => 8.75, 'longitude' => -75.88]);
        $user->farms()->attach($farm);
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => true, 'lead_days' => 1]);
        Http::fake([self::FORECAST_URL => Http::response($this->forecastPayload(tomorrowRain: 38))]);
        $service = app(LivestockNotificationService::class);

        $this->assertSame(1, $service->dispatchUpcoming());
        $this->assertSame(0, $service->dispatchUpcoming());

        $notification = $user->fresh()->notifications->sole();
        $this->assertSame('weather', $notification->data['kind']);
        $this->assertSame('Lluvia fuerte mañana en Finca Aguacero', $notification->data['title']);
        $this->assertSame('2026-06-11', $notification->data['date']);
        $this->assertSame(route('weather.index', ['farm_id' => $farm->id]), $notification->data['url']);
    }

    public function test_weather_alerts_respect_the_category_preference(): void
    {
        $user = auth()->user();
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        $user->farms()->attach($farm);
        NotificationPreference::query()->create(['user_id' => $user->id, 'enabled' => true, 'lead_days' => 1, 'categories' => ['vaccination']]);
        Http::fake();

        $this->assertSame(0, app(LivestockNotificationService::class)->dispatchUpcoming());

        Http::assertNothingSent();
    }

    public function test_record_command_stores_readings_only_for_located_active_farms(): void
    {
        $located = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        Farm::factory()->create();
        Farm::factory()->create(['latitude' => 5.1, 'longitude' => -74.2, 'status' => 'inactive']);
        Http::fake([self::FORECAST_URL => Http::response($this->forecastPayload())]);

        $this->artisan('weather:record')
            ->expectsOutputToContain('1 lecturas de clima guardadas.')
            ->assertSuccessful();

        $this->assertSame([$located->id], WeatherReading::query()->pluck('farm_id')->all());
    }

    /**
     * Respuesta de Open-Meteo con siete días pasados y siete de pronóstico desde el 10 de junio de 2026.
     *
     * @return array<string, mixed>
     */
    private function forecastPayload(float $tomorrowRain = 2.0, int $tomorrowProbability = 40): array
    {
        $dates = [];
        for ($offset = -7; $offset < 7; $offset++) {
            $dates[] = now()->startOfDay()->addDays($offset)->toDateString();
        }

        $rain = array_fill(0, 14, 2.0);
        $probability = array_fill(0, 14, 40);
        $rain[8] = $tomorrowRain;
        $probability[8] = $tomorrowProbability;

        return [
            'latitude' => 8.75,
            'longitude' => -75.88,
            'utc_offset_seconds' => -18000,
            'timezone' => 'America/Bogota',
            'current' => [
                'time' => '2026-06-10T05:00',
                'temperature_2m' => 27.4,
                'relative_humidity_2m' => 81,
                'apparent_temperature' => 30.1,
                'precipitation' => 0.0,
                'weather_code' => 2,
                'wind_speed_10m' => 9.4,
            ],
            'daily' => [
                'time' => $dates,
                'weather_code' => array_fill(0, 14, 2),
                'temperature_2m_max' => array_fill(0, 14, 30.0),
                'temperature_2m_min' => array_fill(0, 14, 22.0),
                'precipitation_sum' => $rain,
                'precipitation_probability_max' => $probability,
                'wind_speed_10m_max' => array_fill(0, 14, 14.0),
            ],
        ];
    }
}
