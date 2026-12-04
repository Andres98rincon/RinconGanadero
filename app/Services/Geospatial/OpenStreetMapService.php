<?php

namespace App\Services\Geospatial;

use App\Models\Farm;

/**
 * Hidrografía (ríos, quebradas, canales, cuerpos de agua) y vías alrededor de la finca desde
 * OpenStreetMap por medio de Overpass API (gratuito, ODbL). La cobertura depende de lo que la
 * comunidad haya cartografiado en cada zona.
 */
class OpenStreetMapService
{
    public const SOURCE = '© colaboradores de OpenStreetMap (ODbL), vía Overpass API';

    /** Lado máximo del recuadro consultado, en grados (~22 km), para no abusar del servicio. */
    public const MAX_SPAN_DEGREES = 0.2;

    public const WATERWAY_LABELS = [
        'river' => 'Río',
        'stream' => 'Quebrada',
        'canal' => 'Canal',
        'ditch' => 'Zanja o acequia',
        'drain' => 'Drenaje',
        'water' => 'Cuerpo de agua',
    ];

    public const ROAD_LABELS = [
        'primary' => 'Vía principal',
        'secondary' => 'Vía secundaria',
        'tertiary' => 'Vía terciaria',
        'unclassified' => 'Vía rural',
        'residential' => 'Vía residencial',
        'track' => 'Carreteable o trocha',
        'path' => 'Camino o sendero',
    ];

    public function __construct(private GeospatialGateway $gateway) {}

    /**
     * @param  array{west: float, south: float, east: float, north: float}  $bounds
     * @return array{type: string, features: list<array<string, mixed>>, source: string}|null
     */
    public function hydrographyAndRoads(array $bounds, ?Farm $farm = null): ?array
    {
        $bounds = $this->limit($bounds);
        $box = implode(',', [round($bounds['south'], 4), round($bounds['west'], 4), round($bounds['north'], 4), round($bounds['east'], 4)]);
        $query = '[out:json][timeout:25];('
            .'way["waterway"~"^(river|stream|canal|ditch|drain)$"]('.$box.');'
            .'way["natural"="water"]('.$box.');'
            .'way["highway"~"^('.implode('|', array_keys(self::ROAD_LABELS)).')$"]('.$box.');'
            .');out geom 1500;';

        return $this->gateway->remember('overpass', 'hydrography-roads', ['bbox' => $box], $farm, function () use ($query): ?array {
            $response = $this->gateway->http()->asForm()->post((string) config('services.geospatial.overpass_url'), ['data' => $query]);
            $elements = $response->json('elements');

            if (! $response->successful() || ! is_array($elements)) {
                return null;
            }

            return [
                'type' => 'FeatureCollection',
                'features' => collect($elements)
                    ->map(fn (mixed $element): ?array => is_array($element) ? $this->featureFrom($element) : null)
                    ->filter()
                    ->values()
                    ->all(),
                'source' => self::SOURCE,
            ];
        }, 7 * 86_400);
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array<string, mixed>|null
     */
    private function featureFrom(array $element): ?array
    {
        $tags = is_array($element['tags'] ?? null) ? $element['tags'] : [];
        $positions = collect(is_array($element['geometry'] ?? null) ? $element['geometry'] : [])
            ->filter(fn (mixed $node): bool => is_array($node) && is_numeric($node['lat'] ?? null) && is_numeric($node['lon'] ?? null))
            ->map(fn (array $node): array => [round((float) $node['lon'], 6), round((float) $node['lat'], 6)])
            ->values()
            ->all();

        if (count($positions) < 2) {
            return null;
        }

        $waterway = $tags['waterway'] ?? (($tags['natural'] ?? null) === 'water' ? 'water' : null);
        $highway = $tags['highway'] ?? null;
        $isArea = $waterway === 'water' && $positions[0] === end($positions) && count($positions) >= 4;

        if ($waterway !== null && isset(self::WATERWAY_LABELS[$waterway])) {
            $kind = 'water';
            $category = $waterway;
            $label = self::WATERWAY_LABELS[$waterway];
        } elseif ($highway !== null && isset(self::ROAD_LABELS[$highway])) {
            $kind = 'road';
            $category = $highway;
            $label = self::ROAD_LABELS[$highway];
        } else {
            return null;
        }

        return [
            'type' => 'Feature',
            'geometry' => $isArea
                ? ['type' => 'Polygon', 'coordinates' => [$positions]]
                : ['type' => 'LineString', 'coordinates' => $positions],
            'properties' => [
                'kind' => $kind,
                'category' => $category,
                'label' => $label,
                'name' => is_string($tags['name'] ?? null) ? $tags['name'] : null,
            ],
        ];
    }

    /**
     * @param  array{west: float, south: float, east: float, north: float}  $bounds
     * @return array{west: float, south: float, east: float, north: float}
     */
    private function limit(array $bounds): array
    {
        $centerLongitude = ($bounds['west'] + $bounds['east']) / 2;
        $centerLatitude = ($bounds['south'] + $bounds['north']) / 2;
        $halfWidth = min(self::MAX_SPAN_DEGREES, $bounds['east'] - $bounds['west']) / 2;
        $halfHeight = min(self::MAX_SPAN_DEGREES, $bounds['north'] - $bounds['south']) / 2;

        return [
            'west' => $centerLongitude - $halfWidth,
            'south' => $centerLatitude - $halfHeight,
            'east' => $centerLongitude + $halfWidth,
            'north' => $centerLatitude + $halfHeight,
        ];
    }
}
