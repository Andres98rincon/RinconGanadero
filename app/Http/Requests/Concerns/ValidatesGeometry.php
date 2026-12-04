<?php

namespace App\Http\Requests\Concerns;

use App\Services\Geospatial\GeospatialService;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Acepta una geometría GeoJSON (como arreglo o texto JSON), la valida y la deja normalizada.
 */
trait ValidatesGeometry
{
    /** @var array{type: string, coordinates: array<mixed>}|null */
    private ?array $normalizedGeometry = null;

    /**
     * @return array{type: string, coordinates: array<mixed>}|null
     */
    public function geometry(): ?array
    {
        return $this->normalizedGeometry;
    }

    protected function decodeGeometryInput(string $field = 'geometry'): void
    {
        $value = $this->input($field);

        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            $this->merge([$field => is_array($decoded) ? $decoded : '__invalid__']);
        } elseif (is_string($value)) {
            $this->merge([$field => null]);
        }
    }

    /**
     * @param  'polygon'|'line'|'any'  $kind
     */
    protected function normalizeGeometryAfterValidation(Validator $validator, string $kind, string $field = 'geometry'): void
    {
        $value = $this->input($field);

        if ($value === null || $validator->errors()->has($field)) {
            return;
        }

        if (! is_array($value)) {
            $validator->errors()->add($field, 'La geometría no es un GeoJSON válido.');

            return;
        }

        $service = app(GeospatialService::class);
        $type = $this->geometryTypeOf($value);

        try {
            $this->normalizedGeometry = match (true) {
                $kind === 'polygon', in_array($type, ['Polygon', 'MultiPolygon'], true) => $service->normalizePolygon($value),
                $type === 'LineString' => $service->normalizeLine($value),
                $type === 'Point' => $this->normalizePoint($value),
                default => throw new InvalidArgumentException('Tipo de geometría no admitido.'),
            };

            if ($kind === 'line' && $this->normalizedGeometry['type'] !== 'LineString') {
                throw new InvalidArgumentException('Se esperaba una línea.');
            }
        } catch (InvalidArgumentException $exception) {
            $validator->errors()->add($field, $exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function geometryTypeOf(array $value): ?string
    {
        return match ($value['type'] ?? null) {
            'Feature' => is_array($value['geometry'] ?? null) ? ($value['geometry']['type'] ?? null) : null,
            'FeatureCollection' => 'FeatureCollection',
            default => $value['type'] ?? null,
        };
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array{type: string, coordinates: array{0: float, 1: float}}
     */
    private function normalizePoint(array $value): array
    {
        $geometry = ($value['type'] ?? null) === 'Feature' ? $value['geometry'] : $value;
        $coordinates = $geometry['coordinates'] ?? null;

        if (! is_array($coordinates) || ! is_numeric($coordinates[0] ?? null) || ! is_numeric($coordinates[1] ?? null)) {
            throw new InvalidArgumentException('El punto no es válido.');
        }

        $bounds = GeospatialService::COLOMBIA_BOUNDS;
        [$longitude, $latitude] = [(float) $coordinates[0], (float) $coordinates[1]];

        if ($longitude < $bounds['west'] || $longitude > $bounds['east'] || $latitude < $bounds['south'] || $latitude > $bounds['north']) {
            throw new InvalidArgumentException('El punto está fuera de Colombia.');
        }

        return ['type' => 'Point', 'coordinates' => [round($longitude, 7), round($latitude, 7)]];
    }
}
