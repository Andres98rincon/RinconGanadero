<?php

namespace Tests\Unit;

use App\Services\Geospatial\GeospatialService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class GeospatialServiceTest extends TestCase
{
    public function test_area_and_perimeter_of_a_small_square_match_the_geodesic_values(): void
    {
        $service = new GeospatialService;
        $square = $service->normalizePolygon($this->square(-73.0, 4.0, 0.001));

        // Lado norte-sur: 0,001° ≈ 111,32 m; lado este-oeste a 4° de latitud ≈ 111,05 m.
        $this->assertEqualsWithDelta(12_362, $service->area($square), 62);
        $this->assertEqualsWithDelta(444.7, $service->perimeter($square), 2.2);
        $this->assertCount(4, $service->vertices($square));
        $this->assertEqualsWithDelta(4.0005, $service->centroid($square)['latitude'], 0.000001);
    }

    public function test_a_hole_is_subtracted_from_the_area_and_points_inside_it_are_outside_the_polygon(): void
    {
        $service = new GeospatialService;
        $outer = $this->square(-73.0, 4.0, 0.002)['coordinates'][0];
        $hole = $this->square(-72.9995, 4.0005, 0.001)['coordinates'][0];
        $polygon = $service->normalizePolygon(['type' => 'Polygon', 'coordinates' => [$outer, $hole]]);
        $solid = $service->normalizePolygon(['type' => 'Polygon', 'coordinates' => [$outer]]);

        $this->assertEqualsWithDelta($service->area($solid) * 0.75, $service->area($polygon), 1);
        $this->assertFalse($service->containsPoint($polygon, [-72.999, 4.001]));
        $this->assertTrue($service->containsPoint($polygon, [-72.9998, 4.0002]));
    }

    public function test_rings_outside_colombia_are_discarded_and_open_rings_are_closed(): void
    {
        $service = new GeospatialService;

        $geometry = $service->normalizePolygon([
            'type' => 'Feature',
            'properties' => [],
            'geometry' => ['type' => 'MultiPolygon', 'coordinates' => [
                [[[-107.1, 4.0], [-107.0, 4.0], [-107.0, 4.1], [-107.1, 4.0]]],
                [[[-73.0, 4.0], [-72.999, 4.0], [-72.999, 4.001], [-73.0, 4.001]]],
            ]],
        ]);

        $this->assertSame('Polygon', $geometry['type']);
        $this->assertCount(5, $geometry['coordinates'][0]);
        $this->assertSame($geometry['coordinates'][0][0], $geometry['coordinates'][0][4]);
    }

    public function test_geojson_without_a_valid_polygon_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new GeospatialService)->normalizePolygon(['type' => 'LineString', 'coordinates' => [[-73.0, 4.0], [-72.9, 4.1]]]);
    }

    public function test_vertices_slightly_outside_are_tolerated_but_clearly_outside_ones_are_reported(): void
    {
        $service = new GeospatialService;
        $farm = $service->normalizePolygon($this->square(-73.0, 4.0, 0.001));

        // 0,00001° ≈ 1,1 m fuera del borde este; 0,0002° ≈ 22 m fuera.
        $nearlyInside = $service->normalizePolygon($this->square(-72.9995, 4.0002, 0.000510));
        $outside = $service->normalizePolygon($this->square(-72.9995, 4.0002, 0.0007));

        $this->assertSame([], $service->verticesOutside($farm, $nearlyInside, 3.0));
        $this->assertCount(2, $service->verticesOutside($farm, $outside, 3.0));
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
