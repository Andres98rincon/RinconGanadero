<?php

namespace App\Services\Geospatial;

use InvalidArgumentException;

/**
 * Cálculos geodésicos sobre GeoJSON (WGS84, longitud-latitud) sin dependencias externas.
 *
 * Las áreas se calculan sobre el elipsoide aproximado por una esfera de radio WGS84, igual que
 * Leaflet y Turf, por lo que son más fieles que el campo Shape__Area del catastro (Web Mercator).
 *
 * @phpstan-type Position array{0: float, 1: float}
 * @phpstan-type Geometry array{type: string, coordinates: array<mixed>}
 */
class GeospatialService
{
    public const EARTH_RADIUS_M = 6378137.0;

    /** Recuadro amplio de Colombia (incluye San Andrés) para descartar anillos corruptos. */
    public const COLOMBIA_BOUNDS = ['west' => -82.5, 'south' => -4.5, 'east' => -66.0, 'north' => 16.5];

    public const MAX_VERTICES = 5000;

    /**
     * Convierte un Feature, FeatureCollection o geometría en un Polygon o MultiPolygon válido.
     *
     * @param  array<string, mixed>  $geojson
     * @return Geometry
     *
     * @throws InvalidArgumentException
     */
    public function normalizePolygon(array $geojson): array
    {
        $polygons = [];

        foreach ($this->geometriesOf($geojson) as $geometry) {
            $type = $geometry['type'] ?? null;
            $coordinates = $geometry['coordinates'] ?? null;

            if (! is_array($coordinates)) {
                continue;
            }

            if ($type === 'Polygon') {
                $polygons[] = $coordinates;
            } elseif ($type === 'MultiPolygon') {
                array_push($polygons, ...array_values($coordinates));
            }
        }

        $cleanPolygons = [];

        foreach ($polygons as $polygon) {
            $rings = [];

            foreach (is_array($polygon) ? array_values($polygon) : [] as $ring) {
                $cleanRing = $this->cleanRing($ring);

                if ($cleanRing !== null) {
                    $rings[] = $cleanRing;
                } elseif ($rings === []) {
                    // Sin anillo exterior válido el polígono completo se descarta.
                    break;
                }
            }

            if ($rings !== []) {
                $cleanPolygons[] = $rings;
            }
        }

        if ($cleanPolygons === []) {
            throw new InvalidArgumentException('El archivo no contiene un polígono válido dentro de Colombia.');
        }

        $vertexCount = array_sum(array_map(
            fn (array $polygon): int => array_sum(array_map('count', $polygon)),
            $cleanPolygons,
        ));

        if ($vertexCount > self::MAX_VERTICES) {
            throw new InvalidArgumentException('El polígono tiene demasiados vértices ('.$vertexCount.'). Simplifícalo a menos de '.self::MAX_VERTICES.'.');
        }

        return count($cleanPolygons) === 1
            ? ['type' => 'Polygon', 'coordinates' => $cleanPolygons[0]]
            : ['type' => 'MultiPolygon', 'coordinates' => $cleanPolygons];
    }

    /**
     * Convierte un Feature o geometría en un LineString válido.
     *
     * @param  array<string, mixed>  $geojson
     * @return Geometry
     */
    public function normalizeLine(array $geojson): array
    {
        $geometry = $this->geometriesOf($geojson)[0] ?? [];

        if (($geometry['type'] ?? null) !== 'LineString' || ! is_array($geometry['coordinates'] ?? null)) {
            throw new InvalidArgumentException('La línea no es válida.');
        }

        $positions = [];

        foreach ($geometry['coordinates'] as $position) {
            $clean = $this->cleanPosition($position);

            if ($clean === null) {
                throw new InvalidArgumentException('La línea tiene coordenadas fuera de Colombia.');
            }

            $positions[] = $clean;
        }

        if (count($positions) < 2 || count($positions) > self::MAX_VERTICES) {
            throw new InvalidArgumentException('La línea debe tener entre 2 y '.self::MAX_VERTICES.' puntos.');
        }

        return ['type' => 'LineString', 'coordinates' => $positions];
    }

    /**
     * Área geodésica en metros cuadrados (anillos interiores restan).
     *
     * @param  Geometry  $geometry
     */
    public function area(array $geometry): float
    {
        $total = 0.0;

        foreach ($this->polygonsOf($geometry) as $polygon) {
            foreach ($polygon as $index => $ring) {
                $ringArea = abs($this->ringArea($ring));
                $total += $index === 0 ? $ringArea : -$ringArea;
            }
        }

        return max(0.0, $total);
    }

    /**
     * Perímetro en metros de los anillos exteriores.
     *
     * @param  Geometry  $geometry
     */
    public function perimeter(array $geometry): float
    {
        $total = 0.0;

        foreach ($this->polygonsOf($geometry) as $polygon) {
            $total += $this->lineLength($polygon[0]);
        }

        return $total;
    }

    /**
     * @param  list<Position>  $positions
     */
    public function lineLength(array $positions): float
    {
        $length = 0.0;

        for ($index = 1, $count = count($positions); $index < $count; $index++) {
            $length += $this->distance($positions[$index - 1], $positions[$index]);
        }

        return $length;
    }

    /**
     * Distancia de círculo máximo (haversine) en metros.
     *
     * @param  Position  $from
     * @param  Position  $to
     */
    public function distance(array $from, array $to): float
    {
        $latitudeFrom = deg2rad($from[1]);
        $latitudeTo = deg2rad($to[1]);
        $deltaLatitude = $latitudeTo - $latitudeFrom;
        $deltaLongitude = deg2rad($to[0] - $from[0]);

        $haversine = sin($deltaLatitude / 2) ** 2 + cos($latitudeFrom) * cos($latitudeTo) * sin($deltaLongitude / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($haversine)));
    }

    /**
     * Vértices del anillo exterior de cada polígono, numerados, con la longitud del lado que inicia en cada uno.
     *
     * @param  Geometry  $geometry
     * @return list<array{polygon: int, number: int, latitude: float, longitude: float, side_length_m: float}>
     */
    public function vertices(array $geometry): array
    {
        $vertices = [];

        foreach ($this->polygonsOf($geometry) as $polygonIndex => $polygon) {
            $ring = $polygon[0];

            for ($index = 0, $count = count($ring) - 1; $index < $count; $index++) {
                $vertices[] = [
                    'polygon' => $polygonIndex + 1,
                    'number' => $index + 1,
                    'latitude' => round($ring[$index][1], 7),
                    'longitude' => round($ring[$index][0], 7),
                    'side_length_m' => round($this->distance($ring[$index], $ring[$index + 1]), 2),
                ];
            }
        }

        return $vertices;
    }

    /**
     * Centroide aproximado (ponderado por área en coordenadas geográficas) del polígono mayor.
     *
     * @param  Geometry  $geometry
     * @return array{latitude: float, longitude: float}
     */
    public function centroid(array $geometry): array
    {
        if ($geometry['type'] === 'LineString') {
            return $this->midpointAlong($geometry['coordinates']);
        }

        if ($geometry['type'] === 'Point') {
            return ['latitude' => round($geometry['coordinates'][1], 7), 'longitude' => round($geometry['coordinates'][0], 7)];
        }

        $largest = collect($this->polygonsOf($geometry))
            ->sortByDesc(fn (array $polygon): float => abs($this->ringArea($polygon[0])))
            ->first();
        $ring = $largest[0];

        $signedArea = 0.0;
        $x = 0.0;
        $y = 0.0;

        for ($index = 0, $count = count($ring) - 1; $index < $count; $index++) {
            [$x0, $y0] = $ring[$index];
            [$x1, $y1] = $ring[$index + 1];
            $cross = $x0 * $y1 - $x1 * $y0;
            $signedArea += $cross;
            $x += ($x0 + $x1) * $cross;
            $y += ($y0 + $y1) * $cross;
        }

        if (abs($signedArea) < 1e-14) {
            return ['latitude' => round($ring[0][1], 7), 'longitude' => round($ring[0][0], 7)];
        }

        return [
            'latitude' => round($y / (3 * $signedArea), 7),
            'longitude' => round($x / (3 * $signedArea), 7),
        ];
    }

    /**
     * Punto situado a la mitad del recorrido de una línea.
     *
     * @param  list<Position>  $positions
     * @return array{latitude: float, longitude: float}
     */
    public function midpointAlong(array $positions): array
    {
        $half = $this->lineLength($positions) / 2;
        $travelled = 0.0;

        for ($index = 1, $count = count($positions); $index < $count; $index++) {
            $segment = $this->distance($positions[$index - 1], $positions[$index]);

            if ($segment > 0 && $travelled + $segment >= $half) {
                $ratio = ($half - $travelled) / $segment;

                return [
                    'latitude' => round($positions[$index - 1][1] + ($positions[$index][1] - $positions[$index - 1][1]) * $ratio, 7),
                    'longitude' => round($positions[$index - 1][0] + ($positions[$index][0] - $positions[$index - 1][0]) * $ratio, 7),
                ];
            }

            $travelled += $segment;
        }

        return ['latitude' => round($positions[0][1], 7), 'longitude' => round($positions[0][0], 7)];
    }

    /**
     * @param  Geometry  $geometry
     * @return array{west: float, south: float, east: float, north: float}
     */
    public function bounds(array $geometry): array
    {
        $positions = $this->positionsOf($geometry);
        $longitudes = array_column($positions, 0);
        $latitudes = array_column($positions, 1);

        return [
            'west' => min($longitudes),
            'south' => min($latitudes),
            'east' => max($longitudes),
            'north' => max($latitudes),
        ];
    }

    /**
     * @param  Position  $point
     * @param  Geometry  $geometry  Polygon o MultiPolygon
     */
    public function containsPoint(array $geometry, array $point): bool
    {
        foreach ($this->polygonsOf($geometry) as $polygon) {
            if (! $this->ringContains($polygon[0], $point)) {
                continue;
            }

            $insideHole = false;

            foreach (array_slice($polygon, 1) as $hole) {
                if ($this->ringContains($hole, $point)) {
                    $insideHole = true;
                    break;
                }
            }

            if (! $insideHole) {
                return true;
            }
        }

        return false;
    }

    /**
     * Vértices de una geometría que quedan fuera del contenedor, con una tolerancia en metros
     * para absorber la diferencia de precisión entre el catastro y lo dibujado a mano.
     *
     * @param  Geometry  $container
     * @param  Geometry  $geometry
     * @return list<Position>
     */
    public function verticesOutside(array $container, array $geometry, float $toleranceMeters = 3.0): array
    {
        $outside = [];

        foreach ($this->positionsOf($geometry) as $position) {
            if ($this->containsPoint($container, $position)) {
                continue;
            }

            if ($toleranceMeters > 0 && $this->distanceToRings($container, $position) <= $toleranceMeters) {
                continue;
            }

            $outside[] = $position;
        }

        return array_values(array_unique($outside, SORT_REGULAR));
    }

    /**
     * Resumen listo para mostrar: área, perímetro, vértices y lados.
     *
     * @param  Geometry  $geometry
     * @return array{area_m2: float, area_hectares: float, perimeter_m: float, centroid: array{latitude: float, longitude: float}, bounds: array{west: float, south: float, east: float, north: float}, vertices: list<array{polygon: int, number: int, latitude: float, longitude: float, side_length_m: float}>}
     */
    public function measurements(array $geometry): array
    {
        $area = $this->area($geometry);

        return [
            'area_m2' => round($area, 2),
            'area_hectares' => round($area / 10_000, 4),
            'perimeter_m' => round($this->perimeter($geometry), 2),
            'centroid' => $this->centroid($geometry),
            'bounds' => $this->bounds($geometry),
            'vertices' => $this->vertices($geometry),
        ];
    }

    /**
     * @param  array<string, mixed>  $geojson
     * @return list<array<string, mixed>>
     */
    private function geometriesOf(array $geojson): array
    {
        return match ($geojson['type'] ?? null) {
            'FeatureCollection' => collect(is_array($geojson['features'] ?? null) ? $geojson['features'] : [])
                ->filter(fn (mixed $feature): bool => is_array($feature) && is_array($feature['geometry'] ?? null))
                ->flatMap(fn (array $feature): array => $this->geometriesOf($feature['geometry']))
                ->values()
                ->all(),
            'Feature' => is_array($geojson['geometry'] ?? null) ? $this->geometriesOf($geojson['geometry']) : [],
            'GeometryCollection' => collect(is_array($geojson['geometries'] ?? null) ? $geojson['geometries'] : [])
                ->filter(fn (mixed $geometry): bool => is_array($geometry))
                ->flatMap(fn (array $geometry): array => $this->geometriesOf($geometry))
                ->values()
                ->all(),
            default => [$geojson],
        };
    }

    /**
     * @return list<Position>|null
     */
    private function cleanRing(mixed $ring): ?array
    {
        if (! is_array($ring)) {
            return null;
        }

        $positions = [];

        foreach ($ring as $position) {
            $clean = $this->cleanPosition($position);

            if ($clean === null) {
                return null;
            }

            if ($positions === [] || end($positions) !== $clean) {
                $positions[] = $clean;
            }
        }

        if ($positions !== [] && $positions[0] !== end($positions)) {
            $positions[] = $positions[0];
        }

        // Un anillo cerrado necesita al menos tres vértices distintos.
        return count($positions) >= 4 ? $positions : null;
    }

    /**
     * @return Position|null
     */
    private function cleanPosition(mixed $position): ?array
    {
        if (! is_array($position) || ! is_numeric($position[0] ?? null) || ! is_numeric($position[1] ?? null)) {
            return null;
        }

        $longitude = round((float) $position[0], 8);
        $latitude = round((float) $position[1], 8);
        $bounds = self::COLOMBIA_BOUNDS;

        if ($longitude < $bounds['west'] || $longitude > $bounds['east'] || $latitude < $bounds['south'] || $latitude > $bounds['north']) {
            return null;
        }

        return [$longitude, $latitude];
    }

    /**
     * @param  Geometry  $geometry
     * @return list<list<list<Position>>>
     */
    private function polygonsOf(array $geometry): array
    {
        return match ($geometry['type'] ?? null) {
            'Polygon' => [$geometry['coordinates']],
            'MultiPolygon' => array_values($geometry['coordinates']),
            default => [],
        };
    }

    /**
     * @param  Geometry  $geometry
     * @return list<Position>
     */
    private function positionsOf(array $geometry): array
    {
        return match ($geometry['type'] ?? null) {
            'Point' => [$geometry['coordinates']],
            'LineString' => $geometry['coordinates'],
            'Polygon', 'MultiPolygon' => collect($this->polygonsOf($geometry))
                ->flatMap(fn (array $polygon): array => array_merge(...array_map(fn (array $ring): array => array_slice($ring, 0, -1), $polygon)))
                ->values()
                ->all(),
            default => [],
        };
    }

    /**
     * Área esférica con signo de un anillo (algoritmo de Chamberlain y Duquette, el mismo de Leaflet y Turf).
     *
     * @param  list<Position>  $ring
     */
    private function ringArea(array $ring): float
    {
        $area = 0.0;

        for ($index = 0, $count = count($ring) - 1; $index < $count; $index++) {
            $area += deg2rad($ring[$index + 1][0] - $ring[$index][0])
                * (2 + sin(deg2rad($ring[$index][1])) + sin(deg2rad($ring[$index + 1][1])));
        }

        return $area * self::EARTH_RADIUS_M * self::EARTH_RADIUS_M / 2;
    }

    /**
     * @param  list<Position>  $ring
     * @param  Position  $point
     */
    private function ringContains(array $ring, array $point): bool
    {
        [$x, $y] = $point;
        $inside = false;

        for ($index = 0, $previous = count($ring) - 1; $index < count($ring); $previous = $index++) {
            [$xi, $yi] = $ring[$index];
            [$xj, $yj] = $ring[$previous];

            if ((($yi > $y) !== ($yj > $y)) && ($x < ($xj - $xi) * ($y - $yi) / (($yj - $yi) ?: 1e-15) + $xi)) {
                $inside = ! $inside;
            }
        }

        return $inside;
    }

    /**
     * Distancia aproximada en metros del punto al borde más cercano del contenedor.
     *
     * @param  Geometry  $geometry
     * @param  Position  $point
     */
    private function distanceToRings(array $geometry, array $point): float
    {
        $closest = INF;
        $metersPerDegreeLatitude = 111_320.0;
        $metersPerDegreeLongitude = 111_320.0 * cos(deg2rad($point[1]));

        foreach ($this->polygonsOf($geometry) as $polygon) {
            foreach ($polygon as $ring) {
                for ($index = 1, $count = count($ring); $index < $count; $index++) {
                    // Proyección local equirrectangular: suficiente para tolerancias de pocos metros.
                    $ax = ($ring[$index - 1][0] - $point[0]) * $metersPerDegreeLongitude;
                    $ay = ($ring[$index - 1][1] - $point[1]) * $metersPerDegreeLatitude;
                    $bx = ($ring[$index][0] - $point[0]) * $metersPerDegreeLongitude;
                    $by = ($ring[$index][1] - $point[1]) * $metersPerDegreeLatitude;
                    $dx = $bx - $ax;
                    $dy = $by - $ay;
                    $lengthSquared = $dx * $dx + $dy * $dy;
                    $t = $lengthSquared > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $lengthSquared)) : 0.0;
                    $closest = min($closest, hypot($ax + $t * $dx, $ay + $t * $dy));
                }
            }
        }

        return $closest;
    }
}
