<?php

namespace App\Services\Geospatial;

/**
 * Capas base del mapa. Solo fuentes libres y verificadas: no se usan Google ni Esri.
 *
 * - OpenStreetMap: ODbL, uso permitido con atribución y respetando su política de teselas.
 * - OpenTopoMap: CC BY-SA, relieve con curvas de nivel.
 * - EOX Sentinel-2 cloudless 2016: CC BY 4.0, uso libre con atribución.
 * - EOX Sentinel-2 cloudless 2025: CC BY-NC-SA 4.0, SOLO uso no comercial.
 *
 * @phpstan-type BaseLayer array{key: string, label: string, url: string, attribution: string, max_zoom: int, max_native_zoom: int, license: string, commercial_use: bool, description: string}
 */
class SatelliteMapService
{
    /**
     * @return list<BaseLayer>
     */
    public function baseLayers(): array
    {
        return [
            [
                'key' => 'satellite',
                'label' => 'Satélite Sentinel-2 2016',
                'url' => 'https://tiles.maps.eox.at/wmts/1.0.0/s2cloudless_3857/default/g/{z}/{y}/{x}.jpg',
                'attribution' => '<a href="https://s2maps.eu" target="_blank" rel="noopener">Sentinel-2 cloudless</a> by EOX IT Services GmbH (Contains modified Copernicus Sentinel data 2016)',
                'max_zoom' => 19,
                'max_native_zoom' => 15,
                'license' => 'CC BY 4.0',
                'commercial_use' => true,
                'description' => 'Mosaico sin nubes de 10 m. Libre para cualquier uso con atribución.',
            ],
            [
                'key' => 'satellite-recent',
                'label' => 'Satélite Sentinel-2 2025',
                'url' => 'https://tiles.maps.eox.at/wmts/1.0.0/s2cloudless-2025_3857/default/g/{z}/{y}/{x}.jpg',
                'attribution' => '<a href="https://s2maps.eu" target="_blank" rel="noopener">Sentinel-2 cloudless 2025</a> by EOX IT Services GmbH (Contains modified Copernicus Sentinel data 2025) · CC BY-NC-SA 4.0',
                'max_zoom' => 19,
                'max_native_zoom' => 15,
                'license' => 'CC BY-NC-SA 4.0',
                'commercial_use' => false,
                'description' => 'Imagen más reciente. Licencia solo para uso no comercial.',
            ],
            [
                'key' => 'streets',
                'label' => 'Mapa de calles',
                'url' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
                'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a>',
                'max_zoom' => 19,
                'max_native_zoom' => 19,
                'license' => 'ODbL',
                'commercial_use' => true,
                'description' => 'Vías, poblados y nombres de lugares.',
            ],
            [
                'key' => 'topography',
                'label' => 'Topográfico',
                'url' => 'https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png',
                'attribution' => 'Mapa: &copy; <a href="https://opentopomap.org" target="_blank" rel="noopener">OpenTopoMap</a> (CC BY-SA) · Datos: &copy; OpenStreetMap, SRTM',
                'max_zoom' => 17,
                'max_native_zoom' => 17,
                'license' => 'CC BY-SA 3.0',
                'commercial_use' => true,
                'description' => 'Curvas de nivel y sombreado del relieve.',
            ],
        ];
    }

    /**
     * Fuentes de datos para el pie del mapa y del reporte.
     *
     * @return list<array{name: string, use: string, license: string}>
     */
    public function dataSources(): array
    {
        return [
            ['name' => 'IGAC · Base catastral pública', 'use' => 'Predios y linderos catastrales de referencia', 'license' => 'Datos abiertos IGAC'],
            ['name' => TerrainService::MODEL, 'use' => 'Elevación, pendientes y perfiles', 'license' => 'Copernicus DEM, uso libre con atribución'],
            ['name' => SoilAnalysisService::SOURCE, 'use' => 'Estimaciones de textura, pH y carbono', 'license' => 'CC BY 4.0'],
            ['name' => OpenStreetMapService::SOURCE, 'use' => 'Hidrografía y vías', 'license' => 'ODbL'],
            ['name' => 'EOX Sentinel-2 cloudless', 'use' => 'Imagen satelital de fondo', 'license' => '2016: CC BY 4.0 · 2025: CC BY-NC-SA 4.0'],
        ];
    }
}
