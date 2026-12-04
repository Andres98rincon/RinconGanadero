<?php

namespace App\Services\Geospatial;

use App\Models\Farm;

/**
 * Cliente mínimo para servicios ArcGIS REST públicos (FeatureServer), como los del catastro del IGAC.
 */
class ArcGisService
{
    public function __construct(private GeospatialGateway $gateway) {}

    /**
     * Consulta una capa y devuelve un FeatureCollection GeoJSON en WGS84.
     *
     * @param  array<string, scalar>  $parameters
     * @return array{type: string, features: list<array<string, mixed>>}|null
     */
    public function queryLayer(string $layerUrl, array $parameters, string $operation, ?Farm $farm = null): ?array
    {
        $query = $parameters + [
            'outFields' => '*',
            'returnGeometry' => 'true',
            'outSR' => 4326,
            'f' => 'geojson',
        ];

        return $this->gateway->remember('arcgis', $operation, ['url' => $layerUrl] + $query, $farm, function () use ($layerUrl, $query): ?array {
            $response = $this->gateway->http()->get(rtrim($layerUrl, '/').'/query', $query);
            $payload = $response->json();

            if (! $response->successful() || ! is_array($payload) || isset($payload['error']) || ! is_array($payload['features'] ?? null)) {
                return null;
            }

            return ['type' => 'FeatureCollection', 'features' => array_values($payload['features'])];
        });
    }

    /**
     * Nombres de los servicios publicados en un directorio ArcGIS REST.
     *
     * @return list<string>|null
     */
    public function serviceNames(string $servicesUrl): ?array
    {
        $result = $this->gateway->remember('arcgis', 'catalog', ['url' => $servicesUrl], null, function () use ($servicesUrl): ?array {
            $response = $this->gateway->http()->get($servicesUrl, ['f' => 'json']);
            $services = $response->json('services');

            if (! $response->successful() || ! is_array($services)) {
                return null;
            }

            return ['layers' => collect($services)
                ->filter(fn (mixed $service): bool => is_array($service) && ($service['type'] ?? null) === 'FeatureServer')
                ->pluck('name')
                ->map(fn (mixed $name): string => (string) $name)
                ->values()
                ->all()];
        }, 86_400);

        return $result['layers'] ?? null;
    }
}
