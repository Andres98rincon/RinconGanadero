<?php

namespace App\Services\Geospatial;

use App\Models\Farm;
use InvalidArgumentException;
use Throwable;

/**
 * Consulta la base catastral pública del IGAC (datos abiertos, ArcGIS Online del IGAC).
 *
 * Solo cubre los municipios donde el IGAC es gestor catastral: Antioquia, Bogotá, Medellín,
 * Cali, Barranquilla, Montería y otros gestores descentralizados publican en sus propios portales.
 * La matrícula inmobiliaria no es un dato público y no se puede consultar aquí.
 *
 * @phpstan-type Parcel array{code: string, previous_code: ?string, zone: string, municipality_code: ?string, department_code: ?string, vereda_code: ?string, block_code: ?string, geometry: array{type: string, coordinates: array<mixed>}, area_m2: float, perimeter_m: float, centroid: array{latitude: float, longitude: float}, source: string}
 */
class CadastralService
{
    public const NATIONAL_CODE_LENGTH = 30;

    public const PREVIOUS_CODE_LENGTH = 20;

    public const MAX_PARCELS_IN_VIEW = 300;

    public function __construct(
        private ArcGisService $arcGis,
        private GeospatialService $geometry,
    ) {}

    /**
     * Busca por número predial nacional (30 dígitos) o por el número predial anterior / cédula catastral (20 dígitos).
     *
     * @return list<Parcel>|null null si el servicio no respondió
     *
     * @throws InvalidArgumentException si el número no tiene un formato válido
     */
    public function findByCode(string $code, ?Farm $farm = null): ?array
    {
        $digits = preg_replace('/\D/', '', $code) ?? '';

        $field = match (strlen($digits)) {
            self::NATIONAL_CODE_LENGTH => 'CODIGO',
            self::PREVIOUS_CODE_LENGTH => 'CODIGO_ANTERIOR',
            default => throw new InvalidArgumentException('Escribe el número predial nacional (30 dígitos) o el número predial anterior (20 dígitos).'),
        };

        // Solo dígitos: no hay riesgo de inyección en la cláusula where.
        return $this->queryBothZones(['where' => $field." = '".$digits."'"], 'cadastre.code', $farm);
    }

    /**
     * Predio que contiene un punto (búsqueda por GPS o clic en el mapa).
     *
     * @return list<Parcel>|null
     */
    public function findAtPoint(float $latitude, float $longitude, ?Farm $farm = null): ?array
    {
        return $this->queryBothZones([
            'geometry' => round($longitude, 6).','.round($latitude, 6),
            'geometryType' => 'esriGeometryPoint',
            'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects',
            'where' => '1=1',
        ], 'cadastre.point', $farm);
    }

    /**
     * Predios rurales visibles en un recuadro, para la capa de catastro.
     *
     * @param  array{west: float, south: float, east: float, north: float}  $bounds
     * @return list<Parcel>|null
     */
    public function findInBounds(array $bounds, ?Farm $farm = null): ?array
    {
        $envelope = implode(',', array_map(fn (float $value): string => (string) round($value, 5), [$bounds['west'], $bounds['south'], $bounds['east'], $bounds['north']]));

        $collection = $this->arcGis->queryLayer($this->layerUrl('rural'), [
            'geometry' => $envelope,
            'geometryType' => 'esriGeometryEnvelope',
            'inSR' => 4326,
            'spatialRel' => 'esriSpatialRelIntersects',
            'where' => '1=1',
            'resultRecordCount' => self::MAX_PARCELS_IN_VIEW,
            'geometryPrecision' => 6,
        ], 'cadastre.bounds', $farm);

        return $collection === null ? null : $this->parcelsFrom($collection, 'rural');
    }

    /**
     * Servicio vigente: el configurado o, si no hay, el más reciente publicado por el IGAC.
     */
    public function currentService(): string
    {
        $configured = config('services.geospatial.igac.service');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        $prefix = (string) config('services.geospatial.igac.service_prefix');
        $fallback = (string) config('services.geospatial.igac.fallback_service');

        try {
            $names = $this->arcGis->serviceNames((string) config('services.geospatial.igac.services_url')) ?? [];
        } catch (Throwable) {
            $names = [];
        }

        $latest = collect($names)
            ->map(fn (string $name): ?array => preg_match('/^'.preg_quote($prefix, '/').'_(\d{2})_(\d{4})$/', $name, $matches)
                ? ['name' => $name, 'period' => (int) $matches[2] * 100 + (int) $matches[1]]
                : null)
            ->filter()
            ->sortByDesc('period')
            ->first();

        return $latest['name'] ?? $fallback;
    }

    /**
     * @param  array<string, scalar>  $parameters
     * @return list<Parcel>|null
     */
    private function queryBothZones(array $parameters, string $operation, ?Farm $farm): ?array
    {
        $rural = $this->arcGis->queryLayer($this->layerUrl('rural'), $parameters, $operation, $farm);

        if ($rural !== null && $rural['features'] !== []) {
            return $this->parcelsFrom($rural, 'rural');
        }

        $urban = $this->arcGis->queryLayer($this->layerUrl('urban'), $parameters, $operation, $farm);

        if ($urban === null) {
            return $rural === null ? null : [];
        }

        return $this->parcelsFrom($urban, 'urbana');
    }

    private function layerUrl(string $zone): string
    {
        $layer = $zone === 'rural'
            ? config('services.geospatial.igac.rural_parcel_layer')
            : config('services.geospatial.igac.urban_parcel_layer');

        return rtrim((string) config('services.geospatial.igac.services_url'), '/').'/'.$this->currentService().'/FeatureServer/'.$layer;
    }

    /**
     * @param  array{type: string, features: list<array<string, mixed>>}  $collection
     * @return list<Parcel>
     */
    private function parcelsFrom(array $collection, string $zone): array
    {
        $source = 'IGAC · '.str_replace('_', ' ', $this->currentService());
        $parcels = [];

        foreach ($collection['features'] as $feature) {
            $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $code = $this->text($properties['CODIGO'] ?? null);

            if ($code === null) {
                continue;
            }

            try {
                $geometry = $this->geometry->normalizePolygon($feature);
            } catch (InvalidArgumentException) {
                continue;
            }

            $parcels[] = [
                'code' => $code,
                'previous_code' => $this->text($properties['CODIGO_ANTERIOR'] ?? null),
                'zone' => $zone,
                'municipality_code' => $this->text($properties['codigo_municipio'] ?? null) ?? substr($code, 0, 5),
                'department_code' => $this->text($properties['CODIGO_DEPARTAMENTO'] ?? null) ?? substr($code, 0, 2),
                'vereda_code' => $this->text($properties['VEREDA_CODIGO'] ?? null),
                'block_code' => $this->text($properties['MANZANA_CODIGO'] ?? null),
                'geometry' => $geometry,
                'area_m2' => round($this->geometry->area($geometry), 2),
                'perimeter_m' => round($this->geometry->perimeter($geometry), 2),
                'centroid' => $this->geometry->centroid($geometry),
                'source' => $source,
            ];
        }

        return $parcels;
    }

    private function text(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
