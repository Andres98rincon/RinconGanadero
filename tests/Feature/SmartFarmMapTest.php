<?php

namespace Tests\Feature;

use App\AccessControl;
use App\Models\Farm;
use App\Models\GeospatialQueryLog;
use App\Models\Paddock;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SmartFarmMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_map_page_shows_the_farm_with_editing_tools_for_managers(): void
    {
        $farm = Farm::factory()->create(['name' => 'Hacienda El Mapa', 'latitude' => 4.0, 'longitude' => -73.0]);
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero Bajo']);

        $this->get(route('farms.map', $farm))
            ->assertOk()
            ->assertSee('Hacienda El Mapa')
            ->assertSee('Potrero Bajo')
            ->assertSee('Dibujar lindero')
            ->assertSee('no es un levantamiento topográfico ni un lindero jurídico certificado');
    }

    public function test_high_resolution_imagery_is_the_default_layer_only_when_its_key_is_configured(): void
    {
        $farm = Farm::factory()->create(['latitude' => 4.0, 'longitude' => -73.0]);

        config(['services.esri.api_key' => null]);
        $this->get(route('farms.map', $farm))->assertOk()->assertDontSee('Satélite alta resolución');

        config(['services.esri.api_key' => 'clave-prueba']);
        $this->get(route('farms.map', $farm))
            ->assertOk()
            ->assertSeeInOrder(['value="satellite-hd"', 'value="satellite"'], false)
            ->assertSee('World_Imagery', false)
            ->assertSee('token=clave-prueba', false);
    }

    public function test_operator_views_assigned_farm_maps_read_only_and_cannot_open_other_farms(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $farm = Farm::factory()->create();
        $otherFarm = Farm::factory()->create();
        $operator = User::factory()->create()->assignRole(Role::findByName(AccessControl::OPERATOR_ROLE, 'web'));
        $operator->farms()->attach($farm);
        $this->actingAs($operator);

        $this->get(route('farms.map', $farm))
            ->assertOk()
            ->assertDontSee('Dibujar lindero');
        $this->get(route('farms.map', $otherFarm))->assertNotFound();
        $this->putJson(route('farms.map.boundary.update', $farm), ['geometry' => $this->square(-73.0, 4.0, 0.001), 'source' => 'drawn'])
            ->assertForbidden();

        $this->assertNull($farm->fresh()->boundary_geojson);
    }

    public function test_drawn_boundary_is_saved_with_geodesic_measurements_and_can_update_the_farm_area(): void
    {
        $farm = Farm::factory()->create(['area_hectares' => 3, 'latitude' => null, 'longitude' => null]);

        $this->putJson(route('farms.map.boundary.update', $farm), [
            'geometry' => ['type' => 'Feature', 'properties' => [], 'geometry' => $this->square(-73.0, 4.0, 0.001)],
            'source' => 'drawn',
            'property_registration_number' => '230-45678',
            'update_area' => true,
        ])
            ->assertOk()
            ->assertJsonPath('map.boundary.source_label', 'Dibujado en el mapa')
            ->assertJsonPath('map.boundary.is_official_reference', false)
            ->assertJsonCount(4, 'map.boundary.measurements.vertices');

        $farm->refresh();
        $this->assertSame('drawn', $farm->boundary_source);
        $this->assertEqualsWithDelta(12_362, (float) $farm->boundary_area_m2, 62);
        $this->assertEqualsWithDelta(444.7, (float) $farm->boundary_perimeter_m, 2.2);
        $this->assertSame('1.2400', $farm->area_hectares);
        $this->assertSame('230-45678', $farm->property_registration_number);
        $this->assertEqualsWithDelta(4.0005, (float) $farm->latitude, 0.00001);
    }

    public function test_cadastral_boundary_requires_its_national_property_number(): void
    {
        $farm = Farm::factory()->create();

        $this->putJson(route('farms.map.boundary.update', $farm), ['geometry' => $this->square(-73.0, 4.0, 0.001), 'source' => 'cadastral'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cadastral_code');

        $this->putJson(route('farms.map.boundary.update', $farm), ['geometry' => $this->square(-120.0, 4.0, 0.001), 'source' => 'drawn'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('geometry');

        $this->assertNull($farm->fresh()->boundary_geojson);
    }

    public function test_cadastre_search_uses_the_latest_igac_service_discards_corrupt_rings_and_is_cached(): void
    {
        config(['services.geospatial.igac.service' => null]);
        $farm = Farm::factory()->create();
        $code = '505730001000000010012000000000';
        Http::fake(function (Request $request) use ($code) {
            if (str_ends_with(parse_url($request->url(), PHP_URL_PATH), '/rest/services')) {
                return Http::response(['services' => [
                    ['name' => 'Base_Catastral_Publica_del_Gestor_IGAC_06_2026', 'type' => 'FeatureServer'],
                    ['name' => 'Base_Catastral_Publica_del_Gestor_IGAC_10_2026', 'type' => 'FeatureServer'],
                    ['name' => 'Base_Catastral_Publica_IGAC_de_octubre', 'type' => 'FeatureServer'],
                ]]);
            }

            return Http::response(['type' => 'FeatureCollection', 'features' => [[
                'type' => 'Feature',
                'properties' => ['CODIGO' => $code, 'CODIGO_ANTERIOR' => '50573000100010012000', 'codigo_municipio' => '50573', 'VEREDA_CODIGO' => '505730001', 'Shape__Area' => 99_999],
                'geometry' => ['type' => 'MultiPolygon', 'coordinates' => [
                    [[[-107.1, 4.0], [-107.0, 4.0], [-107.0, 4.1], [-107.1, 4.0]]],
                    $this->square(-73.0, 4.0, 0.001)['coordinates'],
                ]],
            ]]]);
        });

        $first = $this->getJson(route('farms.map.cadastre', ['farm' => $farm, 'code' => '50573-0001-0000-0001-0012-0000-00000']))
            ->assertOk()
            ->assertJsonCount(1, 'parcels')
            ->assertJsonPath('parcels.0.code', $code)
            ->assertJsonPath('parcels.0.zone', 'rural')
            ->assertJsonPath('parcels.0.geometry.type', 'Polygon')
            ->assertJsonPath('parcels.0.source', 'IGAC · Base Catastral Publica del Gestor IGAC 10 2026');
        $this->getJson(route('farms.map.cadastre', ['farm' => $farm, 'code' => $code]))->assertOk();

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'Base_Catastral_Publica_del_Gestor_IGAC_10_2026/FeatureServer/14/query')
            && $request['where'] === "CODIGO = '{$code}'"
            && $request->hasHeader('User-Agent', config('services.geospatial.user_agent')));
        Http::assertSentCount(2);
        $this->assertEqualsWithDelta(12_362, $first->json('parcels.0.area_m2'), 62);
        $this->assertSame(1, GeospatialQueryLog::query()->where('operation', 'cadastre.code')->where('from_cache', true)->count());
    }

    public function test_cadastre_search_rejects_malformed_numbers_without_calling_igac(): void
    {
        $farm = Farm::factory()->create();
        Http::fake();

        $this->getJson(route('farms.map.cadastre', ['farm' => $farm, 'code' => '12345']))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Escribe el número predial nacional (30 dígitos) o el número predial anterior (20 dígitos).');

        Http::assertNothingSent();
    }

    public function test_paddock_drawn_outside_the_boundary_needs_explicit_authorization(): void
    {
        $farm = Farm::factory()->create(['boundary_geojson' => $this->square(-73.0, 4.0, 0.001), 'boundary_source' => 'drawn']);
        $paddock = Paddock::factory()->create(['farm_id' => $farm->id]);
        $geometry = $this->square(-72.9995, 4.0002, 0.0007);

        $this->putJson(route('farms.map.paddocks.update', [$farm, $paddock]), ['geometry' => $geometry])
            ->assertUnprocessable()
            ->assertJsonPath('requires_confirmation', true)
            ->assertJsonCount(2, 'outside_vertices');
        $this->assertNull($paddock->fresh()->boundary_geojson);

        $this->putJson(route('farms.map.paddocks.update', [$farm, $paddock]), ['geometry' => $geometry, 'allow_outside' => true])
            ->assertOk();
        $this->assertTrue($paddock->fresh()->boundary_outside_farm);
    }

    public function test_paddock_created_from_the_map_takes_its_area_and_location_from_the_polygon(): void
    {
        $farm = Farm::factory()->create();

        $this->postJson(route('farms.map.paddocks.store', $farm), [
            'geometry' => $this->square(-73.0, 4.0, 0.001),
            'name' => 'La Ceiba',
            'code' => 'P01',
            'capacity' => 25,
            'color' => '#2f7fb5',
        ])
            ->assertCreated()
            ->assertJsonPath('map.paddocks.0.name', 'La Ceiba')
            ->assertJsonPath('map.paddocks.0.occupancy_status', 'resting');

        $paddock = Paddock::query()->where('farm_id', $farm->id)->sole();
        $this->assertSame('1.24', $paddock->area_hectares);
        $this->assertSame('#2f7fb5', $paddock->color);
        $this->assertSame('4.0005000', $paddock->latitude);
        $this->assertFalse($paddock->boundary_outside_farm);

        $this->postJson(route('farms.map.paddocks.store', $farm), ['geometry' => $this->square(-73.0, 4.0, 0.001), 'name' => 'Otra', 'code' => 'P01'])
            ->assertJsonValidationErrors('code');
    }

    public function test_elevation_profile_summarizes_ascent_descent_and_maximum_slope(): void
    {
        $farm = Farm::factory()->create();
        Http::fake(['api.open-meteo.com/v1/elevation*' => function (Request $request) {
            $points = count(explode(',', $request['latitude']));

            return Http::response(['elevation' => range(100, 100 + $points - 1)]);
        }]);

        $this->postJson(route('farms.map.terrain.profile', $farm), ['line' => ['type' => 'LineString', 'coordinates' => [[-73.0, 4.0], [-73.0, 4.01]]]])
            ->assertOk()
            ->assertJsonCount(60, 'points')
            ->assertJsonPath('min_m', 100)
            ->assertJsonPath('max_m', 159)
            ->assertJsonPath('ascent_m', 59)
            ->assertJsonPath('descent_m', 0)
            ->assertJsonPath('max_slope_percent', 5.3)
            ->assertJsonPath('resolution_m', 90);
    }

    public function test_relief_grid_only_keeps_cells_inside_the_farm_boundary(): void
    {
        $triangle = ['type' => 'Polygon', 'coordinates' => [[[-73.0, 4.0], [-72.99, 4.0], [-73.0, 4.01], [-73.0, 4.0]]]];
        $farm = Farm::factory()->create(['boundary_geojson' => $triangle, 'boundary_source' => 'drawn']);
        Http::fake(['api.open-meteo.com/v1/elevation*' => function (Request $request) {
            $latitudes = explode(',', $request['latitude']);

            return Http::response(['elevation' => array_map(fn (string $latitude): float => round(((float) $latitude - 4.0) * 10_000), $latitudes)]);
        }]);

        $cells = $this->getJson(route('farms.map.terrain.grid', $farm))
            ->assertOk()
            ->assertJsonPath('resolution_m', 90)
            ->json('cells');

        $this->assertGreaterThan(0, count($cells));
        $this->assertLessThan(196, count($cells));
        foreach ($cells as $cell) {
            $this->assertLessThan(4.01, $cell['latitude'] + ($cell['longitude'] + 73.0));
        }
        Http::assertSentCount(2);
    }

    public function test_soil_analysis_converts_soilgrids_units_and_classifies_the_texture(): void
    {
        $farm = Farm::factory()->create();
        $layer = fn (string $name, array $means): array => [
            'name' => $name,
            'unit_measure' => ['d_factor' => 10],
            'depths' => collect(['0-5cm', '5-15cm', '15-30cm'])->map(fn (string $label, int $index): array => ['label' => $label, 'values' => ['mean' => $means[$index]]])->all(),
        ];
        Http::fake(['rest.isric.org/*' => Http::response(['properties' => ['layers' => [
            $layer('clay', [300, 320, 340]),
            $layer('sand', [320, 310, 300]),
            $layer('silt', [380, 370, 360]),
            $layer('phh2o', [52, 52, 52]),
        ]]])]);

        $this->getJson(route('farms.map.soil', ['farm' => $farm, 'latitude' => 9.96, 'longitude' => -75.28]))
            ->assertOk()
            ->assertJsonPath('has_data', true)
            ->assertJsonPath('depths.0-5cm.clay', 30)
            ->assertJsonPath('topsoil.clay', 32.67)
            ->assertJsonPath('texture', 'Franco arcilloso')
            ->assertJsonPath('ph_class', 'Fuertemente ácido')
            ->assertJsonPath('notes.0', 'Suelo ácido: confirma con laboratorio la necesidad de encalado antes de establecer pasturas exigentes.');
    }

    public function test_external_service_failure_is_reported_without_an_error_page(): void
    {
        $farm = Farm::factory()->create();
        Http::fake(['rest.isric.org/*' => Http::response('', 500)]);

        $this->getJson(route('farms.map.soil', ['farm' => $farm, 'latitude' => 9.96, 'longitude' => -75.28]))
            ->assertStatus(503);

        $this->assertDatabaseHas('geospatial_query_logs', ['provider' => 'soilgrids', 'successful' => false, 'farm_id' => $farm->id]);
    }

    public function test_line_infrastructure_with_photos_is_measured_and_shown_on_the_map(): void
    {
        Storage::fake('public');
        $farm = Farm::factory()->create();

        $this->post(route('farms.landmarks.store', $farm), [
            'type' => 'electric_fence',
            'name' => 'Cerca del lindero norte',
            'geometry' => json_encode(['type' => 'LineString', 'coordinates' => [[-73.0, 4.0], [-73.0, 4.001]]]),
            'notes' => 'Energizador solar',
            'photos' => [UploadedFile::fake()->image('cerca.jpg')],
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('map.landmarks.0.type_label', 'Cerca eléctrica')
            ->assertJsonPath('map.landmarks.0.geometry.type', 'LineString')
            ->assertJsonCount(1, 'map.landmarks.0.photos');

        $landmark = $farm->landmarks()->sole();
        $this->assertEqualsWithDelta(111.3, (float) $landmark->length_m, 0.2);
        $this->assertSame('4.0005000', $landmark->latitude);
        Storage::disk('public')->assertExists($landmark->getFirstMedia('photos')->getPathRelativeToRoot());
    }

    public function test_printable_report_lists_boundary_vertices_paddocks_and_sources(): void
    {
        $farm = Farm::factory()->create(['name' => 'Finca Reporte', 'boundary_geojson' => $this->square(-73.0, 4.0, 0.001), 'boundary_source' => 'drawn']);
        Paddock::factory()->create(['farm_id' => $farm->id, 'name' => 'Potrero del Reporte']);

        $this->get(route('farms.map.report', $farm))
            ->assertOk()
            ->assertSee('Reporte cartográfico')
            ->assertSee('Finca Reporte')
            ->assertSee('Origen del lindero: Dibujado en el mapa.')
            ->assertSee('-72.999000')
            ->assertSee('Potrero del Reporte')
            ->assertSee('ISRIC SoilGrids 2.0');
    }

    public function test_geojson_export_includes_boundary_paddocks_and_infrastructure(): void
    {
        $farm = Farm::factory()->create(['name' => 'Finca Exportable', 'boundary_geojson' => $this->square(-73.0, 4.0, 0.002), 'boundary_source' => 'cadastral']);
        Paddock::factory()->create(['farm_id' => $farm->id, 'code' => 'P01', 'boundary_geojson' => $this->square(-73.0, 4.0, 0.001)]);
        $farm->landmarks()->create(['type' => 'water_point', 'name' => 'Bebedero', 'latitude' => 4.0005, 'longitude' => -72.9995]);

        $response = $this->get(route('farms.map.export', $farm))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/geo+json; charset=UTF-8')
            ->assertDownload('mapa-finca-exportable-'.now()->format('Y-m-d').'.geojson');

        $collection = json_decode($response->getContent(), true);
        $this->assertSame(['lindero', 'potrero', 'infraestructura'], array_column(array_column($collection['features'], 'properties'), 'layer'));
        $this->assertSame('Catastro público IGAC', $collection['features'][0]['properties']['source']);
        $this->assertStringContainsString('No constituye', $collection['features'][0]['properties']['legal_notice']);
        $this->assertSame('Point', $collection['features'][2]['geometry']['type']);
    }

    /**
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    private function square(float $west, float $south, float $size): array
    {
        return ['type' => 'Polygon', 'coordinates' => [[
            [$west, $south],
            [$west + $size, $south],
            [$west + $size, $south + $size],
            [$west, $south + $size],
            [$west, $south],
        ]]];
    }
}
