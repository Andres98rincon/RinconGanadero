<?php

namespace App\Services\Geospatial;

use App\Models\Farm;

/**
 * Relieve a partir del modelo digital de elevación Copernicus GLO-90 servido por Open-Meteo
 * (gratuito, sin clave). Resolución aproximada de 90 m: sirve para ver la tendencia del terreno,
 * no para diseño de obras ni curvas de nivel finas.
 */
class TerrainService
{
    public const MODEL = 'Copernicus DEM GLO-90 (vía Open-Meteo)';

    public const RESOLUTION_M = 90;

    public const MAX_POINTS_PER_REQUEST = 100;

    public const PROFILE_SAMPLES = 60;

    public const GRID_SIZE = 14;

    public function __construct(
        private GeospatialGateway $gateway,
        private GeospatialService $geometry,
    ) {}

    /**
     * Elevaciones en metros para una lista de puntos [latitud, longitud].
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return list<float|null>|null
     */
    public function elevations(array $points, ?Farm $farm = null): ?array
    {
        $elevations = [];

        foreach (array_chunk($points, self::MAX_POINTS_PER_REQUEST) as $chunk) {
            $latitudes = implode(',', array_map(fn (array $point): string => (string) round($point[0], 5), $chunk));
            $longitudes = implode(',', array_map(fn (array $point): string => (string) round($point[1], 5), $chunk));

            $result = $this->gateway->remember('open-meteo', 'elevation', ['latitude' => $latitudes, 'longitude' => $longitudes], $farm, function () use ($latitudes, $longitudes): ?array {
                $response = $this->gateway->http()->get((string) config('services.geospatial.elevation_url'), [
                    'latitude' => $latitudes,
                    'longitude' => $longitudes,
                ]);
                $values = $response->json('elevation');

                if (! $response->successful() || ! is_array($values)) {
                    return null;
                }

                return ['points' => array_map(fn (mixed $value): ?float => is_numeric($value) ? round((float) $value, 1) : null, $values)];
            });

            if ($result === null || count($result['points']) !== count($chunk)) {
                return null;
            }

            array_push($elevations, ...$result['points']);
        }

        return $elevations;
    }

    /**
     * Perfil de elevación a lo largo de una línea, muestreado a distancias iguales.
     *
     * @param  array{type: string, coordinates: list<array{0: float, 1: float}>}  $line
     * @return array{points: list<array{distance_m: float, latitude: float, longitude: float, elevation_m: float|null}>, length_m: float, min_m: float|null, max_m: float|null, ascent_m: float, descent_m: float, max_slope_percent: float|null, model: string, resolution_m: int}|null
     */
    public function profile(array $line, ?Farm $farm = null): ?array
    {
        $positions = $line['coordinates'];
        $length = $this->geometry->lineLength($positions);
        $samples = $this->samplesAlong($positions, $length, self::PROFILE_SAMPLES);
        $elevations = $this->elevations(array_map(fn (array $sample): array => [$sample['latitude'], $sample['longitude']], $samples), $farm);

        if ($elevations === null) {
            return null;
        }

        $points = [];
        $ascent = 0.0;
        $descent = 0.0;
        $maxSlope = null;

        foreach ($samples as $index => $sample) {
            $points[] = $sample + ['elevation_m' => $elevations[$index]];

            if ($index === 0 || $elevations[$index] === null || $elevations[$index - 1] === null) {
                continue;
            }

            $rise = $elevations[$index] - $elevations[$index - 1];
            $run = $sample['distance_m'] - $samples[$index - 1]['distance_m'];
            $ascent += max(0, $rise);
            $descent += max(0, -$rise);

            if ($run > 0) {
                $maxSlope = max($maxSlope ?? 0.0, abs($rise) / $run * 100);
            }
        }

        $known = array_values(array_filter($elevations, fn (?float $value): bool => $value !== null));

        return [
            'points' => $points,
            'length_m' => round($length, 1),
            'min_m' => $known === [] ? null : min($known),
            'max_m' => $known === [] ? null : max($known),
            'ascent_m' => round($ascent, 1),
            'descent_m' => round($descent, 1),
            'max_slope_percent' => $maxSlope === null ? null : round($maxSlope, 1),
            'model' => self::MODEL,
            'resolution_m' => self::RESOLUTION_M,
        ];
    }

    /**
     * Malla de elevación y pendiente sobre un recuadro, para colorear el relieve de la finca.
     *
     * @param  array{west: float, south: float, east: float, north: float}  $bounds
     * @return array{cells: list<array{south: float, west: float, north: float, east: float, latitude: float, longitude: float, elevation_m: float|null, slope_percent: float|null, slope_degrees: float|null}>, min_m: float|null, max_m: float|null, cell_size_m: float, model: string, resolution_m: int}|null
     */
    public function grid(array $bounds, ?Farm $farm = null): ?array
    {
        $size = self::GRID_SIZE;
        $latitudeStep = ($bounds['north'] - $bounds['south']) / $size;
        $longitudeStep = ($bounds['east'] - $bounds['west']) / $size;
        $centers = [];

        for ($row = 0; $row < $size; $row++) {
            for ($column = 0; $column < $size; $column++) {
                $centers[] = [
                    $bounds['south'] + ($row + 0.5) * $latitudeStep,
                    $bounds['west'] + ($column + 0.5) * $longitudeStep,
                ];
            }
        }

        $elevations = $this->elevations($centers, $farm);

        if ($elevations === null) {
            return null;
        }

        $middleLatitude = ($bounds['north'] + $bounds['south']) / 2;
        $cellHeight = $this->geometry->distance([$bounds['west'], $bounds['south']], [$bounds['west'], $bounds['south'] + $latitudeStep]);
        $cellWidth = $this->geometry->distance([$bounds['west'], $middleLatitude], [$bounds['west'] + $longitudeStep, $middleLatitude]);
        $at = fn (int $row, int $column): ?float => ($row < 0 || $column < 0 || $row >= $size || $column >= $size) ? null : $elevations[$row * $size + $column];
        $cells = [];

        for ($row = 0; $row < $size; $row++) {
            for ($column = 0; $column < $size; $column++) {
                $slope = $this->slopeAt($at, $row, $column, $cellWidth, $cellHeight);

                $cells[] = [
                    'south' => round($bounds['south'] + $row * $latitudeStep, 7),
                    'west' => round($bounds['west'] + $column * $longitudeStep, 7),
                    'north' => round($bounds['south'] + ($row + 1) * $latitudeStep, 7),
                    'east' => round($bounds['west'] + ($column + 1) * $longitudeStep, 7),
                    'latitude' => round($centers[$row * $size + $column][0], 7),
                    'longitude' => round($centers[$row * $size + $column][1], 7),
                    'elevation_m' => $at($row, $column),
                    'slope_percent' => $slope === null ? null : round($slope, 1),
                    'slope_degrees' => $slope === null ? null : round(rad2deg(atan($slope / 100)), 1),
                ];
            }
        }

        $known = array_values(array_filter($elevations, fn (?float $value): bool => $value !== null));

        return [
            'cells' => $cells,
            'min_m' => $known === [] ? null : min($known),
            'max_m' => $known === [] ? null : max($known),
            'cell_size_m' => round(max($cellWidth, $cellHeight), 1),
            'model' => self::MODEL,
            'resolution_m' => self::RESOLUTION_M,
        ];
    }

    /**
     * Clasificación de pendiente para uso ganadero (porcentaje).
     *
     * @return array{label: string, color: string}
     */
    public static function slopeClass(?float $slopePercent): array
    {
        return match (true) {
            $slopePercent === null => ['label' => 'Sin dato', 'color' => '#9ca3af'],
            $slopePercent < 7 => ['label' => 'Plano a suave (0–7 %)', 'color' => '#4d9a4f'],
            $slopePercent < 12 => ['label' => 'Ondulado (7–12 %)', 'color' => '#b5c637'],
            $slopePercent < 25 => ['label' => 'Inclinado (12–25 %)', 'color' => '#f0b429'],
            $slopePercent < 50 => ['label' => 'Fuerte (25–50 %)', 'color' => '#e0752d'],
            default => ['label' => 'Muy fuerte (> 50 %)', 'color' => '#b42318'],
        };
    }

    /**
     * Pendiente por diferencias centrales (método de Horn simplificado) en porcentaje.
     *
     * @param  callable(int, int): (float|null)  $at
     */
    private function slopeAt(callable $at, int $row, int $column, float $cellWidth, float $cellHeight): ?float
    {
        $center = $at($row, $column);

        if ($center === null || $cellWidth <= 0 || $cellHeight <= 0) {
            return null;
        }

        $east = $at($row, $column + 1);
        $west = $at($row, $column - 1);
        $north = $at($row + 1, $column);
        $south = $at($row - 1, $column);

        $dzdx = match (true) {
            $east !== null && $west !== null => ($east - $west) / (2 * $cellWidth),
            $east !== null => ($east - $center) / $cellWidth,
            $west !== null => ($center - $west) / $cellWidth,
            default => 0.0,
        };
        $dzdy = match (true) {
            $north !== null && $south !== null => ($north - $south) / (2 * $cellHeight),
            $north !== null => ($north - $center) / $cellHeight,
            $south !== null => ($center - $south) / $cellHeight,
            default => 0.0,
        };

        return sqrt($dzdx ** 2 + $dzdy ** 2) * 100;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $positions
     * @return list<array{distance_m: float, latitude: float, longitude: float}>
     */
    private function samplesAlong(array $positions, float $length, int $count): array
    {
        $samples = [];
        $segmentStart = 0.0;
        $segment = 0;
        $segmentLengths = [];

        for ($index = 1; $index < count($positions); $index++) {
            $segmentLengths[] = $this->geometry->distance($positions[$index - 1], $positions[$index]);
        }

        for ($sample = 0; $sample < $count; $sample++) {
            $target = $length * $sample / max(1, $count - 1);

            while ($segment < count($segmentLengths) - 1 && $segmentStart + $segmentLengths[$segment] < $target) {
                $segmentStart += $segmentLengths[$segment];
                $segment++;
            }

            $segmentLength = $segmentLengths[$segment] ?? 0.0;
            $ratio = $segmentLength > 0 ? min(1.0, max(0.0, ($target - $segmentStart) / $segmentLength)) : 0.0;
            [$fromLongitude, $fromLatitude] = $positions[$segment];
            [$toLongitude, $toLatitude] = $positions[$segment + 1];

            $samples[] = [
                'distance_m' => round($target, 1),
                'latitude' => round($fromLatitude + ($toLatitude - $fromLatitude) * $ratio, 6),
                'longitude' => round($fromLongitude + ($toLongitude - $fromLongitude) * $ratio, 6),
            ];
        }

        return $samples;
    }
}
