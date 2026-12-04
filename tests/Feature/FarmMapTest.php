<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\FarmLandmark;
use App\Models\Paddock;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FarmMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_water_point_can_be_marked_and_appears_on_the_farm_map(): void
    {
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        $paddock = Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero La Ceiba']);

        $this->post(route('farms.landmarks.store', $farm), [
            'type' => 'water_point',
            'name' => 'Bebedero de la Ceiba',
            'paddock_id' => $paddock->id,
            'latitude' => 8.7512345,
            'longitude' => -75.8801234,
        ])->assertRedirect(route('farms.show', $farm).'#mapa-finca');

        $this->assertDatabaseHas('farm_landmarks', [
            'farm_id' => $farm->id,
            'paddock_id' => $paddock->id,
            'type' => 'water_point',
            'name' => 'Bebedero de la Ceiba',
        ]);

        $this->get(route('farms.show', $farm))
            ->assertOk()
            ->assertSee('Bebedero de la Ceiba')
            ->assertSee('Bebedero · Potrero La Ceiba');
    }

    public function test_landmark_rejects_a_paddock_from_another_farm(): void
    {
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        $foreignPaddock = Paddock::factory()->create();

        $this->post(route('farms.landmarks.store', $farm), [
            'type' => 'corral',
            'name' => 'Corral prestado',
            'paddock_id' => $foreignPaddock->id,
            'latitude' => 8.75,
            'longitude' => -75.88,
        ])->assertSessionHasErrors('paddock_id');

        $this->assertDatabaseCount('farm_landmarks', 0);
    }

    public function test_landmark_can_only_be_deleted_through_its_own_farm(): void
    {
        $farm = Farm::factory()->create();
        $landmark = FarmLandmark::factory()->create();

        $this->delete(route('farms.landmarks.destroy', [$farm, $landmark]))->assertNotFound();
        $this->assertModelExists($landmark);

        $this->delete(route('farms.landmarks.destroy', [$landmark->farm, $landmark]))->assertRedirect();
        $this->assertModelMissing($landmark);
    }

    public function test_operator_without_farm_edit_permission_cannot_mark_points(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create(['latitude' => 8.75, 'longitude' => -75.88]);
        $operator = User::factory()->create()->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $operator->farms()->attach($farm);
        $this->actingAs($operator);

        $this->post(route('farms.landmarks.store', $farm), [
            'type' => 'gate',
            'name' => 'Portón principal',
            'latitude' => 8.75,
            'longitude' => -75.88,
        ])->assertForbidden();

        $this->assertDatabaseCount('farm_landmarks', 0);
    }

    public function test_paddock_location_is_saved_and_must_include_both_coordinates(): void
    {
        $farm = Farm::factory()->create();
        $paddock = Paddock::factory()->create(['farm_id' => $farm->id]);
        $attributes = ['farm_id' => $farm->id, 'code' => $paddock->code, 'name' => $paddock->name, 'status' => 'active'];

        $this->put(route('paddocks.update', $paddock), $attributes + ['latitude' => 8.7501])
            ->assertSessionHasErrors('longitude');

        $this->put(route('paddocks.update', $paddock), $attributes + ['latitude' => 8.7501, 'longitude' => -75.8802])
            ->assertSessionHasNoErrors();

        $this->assertSame('8.7501000', $paddock->fresh()->latitude);
        $this->assertSame('-75.8802000', $paddock->fresh()->longitude);
    }

    public function test_address_search_returns_coordinates_from_nominatim_and_caches_them(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([
            ['display_name' => 'Montería, Córdoba, Colombia', 'lat' => '8.7479', 'lon' => '-75.8814'],
            ['display_name' => 'Sin coordenadas'],
        ])]);

        $this->getJson(route('geocoding.search', ['q' => 'Montería, Córdoba']))
            ->assertOk()
            ->assertExactJson(['results' => [['label' => 'Montería, Córdoba, Colombia', 'latitude' => 8.7479, 'longitude' => -75.8814]]]);
        $this->getJson(route('geocoding.search', ['q' => 'montería,   córdoba']))->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request['q'] === 'Montería, Córdoba'
            && $request->hasHeader('User-Agent', config('services.nominatim.user_agent')));
    }

    public function test_address_search_reports_when_the_service_is_unavailable(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('', 503)]);

        $this->getJson(route('geocoding.search', ['q' => 'Vereda El Carmen']))
            ->assertStatus(503)
            ->assertJsonPath('message', 'No fue posible consultar el buscador de direcciones. Intenta de nuevo en unos minutos.');
    }
}
