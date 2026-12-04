@extends('layouts.app')

@section('title', 'Mapa de '.$farm->name)
@section('body_class', 'smart-map-page')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.18.3/dist/leaflet-geoman.css" integrity="sha384-gSVA7ZQriVGEfOMW54uY96acRPyZy0cleKq9KVWNxYYR+GWzYmr/o51k9iA5pfQA" crossorigin="anonymous">
    <script src="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.18.3/dist/leaflet-geoman.min.js" integrity="sha384-poTDWI/tmUEt0KLQICK55no+TBavCdngfb6kTay+hdEmU0SkVrXiYpu8OBDmAHf3" crossorigin="anonymous" defer></script>
@endpush

@section('content')
    @php
        $stats = $mapData['stats'];
        $config = [
            'canManage' => $canManageMap,
            'baseLayers' => $baseLayers,
            'urls' => [
                'cadastre' => route('farms.map.cadastre', $farm),
                'cadastreBounds' => route('farms.map.cadastre.bounds', $farm),
                'profile' => route('farms.map.terrain.profile', $farm),
                'grid' => route('farms.map.terrain.grid', $farm),
                'soil' => route('farms.map.soil', $farm),
                'hydrography' => route('farms.map.hydrography', $farm),
                'geocoding' => route('geocoding.search'),
                'boundary' => route('farms.map.boundary.update', $farm),
                'paddocks' => route('farms.map.paddocks.store', $farm),
                'paddockUpdate' => route('farms.map.paddocks.update', [$farm, '__ID__']),
                'paddockBoundary' => route('farms.map.paddocks.boundary.destroy', [$farm, '__ID__']),
                'landmarks' => route('farms.landmarks.store', $farm),
            ],
        ];
    @endphp
    <div class="smart-map" data-smart-map>
        <script type="application/json" data-smart-map-data>@json($mapData)</script>
        <script type="application/json" data-smart-map-config>@json($config)</script>

        <div class="sm-canvas" data-sm-canvas aria-label="Mapa interactivo de {{ $farm->name }}"></div>

        {{-- Barra superior flotante --}}
        <header class="sm-header">
            <div class="sm-title">
                <a class="sm-back" href="{{ route('farms.show', $farm) }}" aria-label="Volver a la ficha de la finca">←</a>
                <div>
                    <span class="sm-eyebrow">Mapa inteligente</span>
                    @if ($farms->count() > 1)
                        <select class="sm-farm-switch" data-no-select2 data-sm-farm-switch aria-label="Cambiar de finca">
                            @foreach ($farms as $option)
                                <option value="{{ route('farms.map', $option) }}" @selected($option->id === $farm->id)>{{ $option->name }}</option>
                            @endforeach
                        </select>
                    @else
                        <strong class="sm-farm-name">{{ $farm->name }}</strong>
                    @endif
                </div>
            </div>
            <form class="sm-search" data-sm-search autocomplete="off">
                <select class="sm-search-mode" data-no-select2 data-sm-search-mode aria-label="Tipo de búsqueda">
                    <option value="code">Número predial</option>
                    <option value="address">Dirección o municipio</option>
                    <option value="coordinates">Coordenadas GPS</option>
                </select>
                <input class="sm-search-input" data-sm-search-input type="search" placeholder="30 dígitos (nacional) o 20 (anterior)" aria-label="Buscar">
                <button class="sm-icon-button sm-search-go" type="submit" aria-label="Buscar">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                </button>
                <div class="sm-search-results" data-sm-search-results hidden></div>
            </form>
            <div class="sm-header-actions">
                <a class="sm-chip" href="{{ route('farms.map.report', $farm) }}" target="_blank" rel="noopener">🖨️ <span>Reporte PDF</span></a>
                <a class="sm-chip" href="{{ route('farms.map.export', $farm) }}">⬇️ <span>GeoJSON</span></a>
            </div>
        </header>

        {{-- Panel de capas --}}
        <aside class="sm-panel sm-layers" data-sm-layers-panel>
            <div class="sm-panel-head">
                <h2>Capas</h2>
                <button type="button" class="sm-icon-button sm-panel-close" data-sm-toggle="layers" aria-label="Cerrar capas">×</button>
            </div>
            <div class="sm-panel-body">
                <p class="sm-section-label">Mapa base</p>
                <div class="sm-base-list" data-sm-base-list>
                    @foreach ($baseLayers as $layer)
                        <label class="sm-base-option">
                            <input type="radio" name="sm-base" value="{{ $layer['key'] }}" @checked($loop->first)>
                            <span class="sm-base-thumb sm-base-thumb-{{ $layer['key'] }}"></span>
                            <span><strong>{{ $layer['label'] }}</strong><small>{{ $layer['license'] }}{{ $layer['commercial_use'] ? '' : ' · uso no comercial' }}</small></span>
                        </label>
                    @endforeach
                </div>

                <p class="sm-section-label">Información de la finca</p>
                <div class="sm-overlay-list">
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="boundary" checked><span class="sm-swatch sm-swatch-boundary"></span>Lindero</label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="paddocks" checked><span class="sm-swatch sm-swatch-paddocks"></span>Potreros</label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="landmarks" checked><span class="sm-swatch sm-swatch-landmarks"></span>Infraestructura</label>
                </div>

                <p class="sm-section-label">Referencia y análisis</p>
                <div class="sm-overlay-list">
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="cadastre"><span class="sm-swatch sm-swatch-cadastre"></span>Catastro IGAC <small>(acerca el mapa)</small></label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="elevation"><span class="sm-swatch sm-swatch-elevation"></span>Elevación</label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="slope"><span class="sm-swatch sm-swatch-slope"></span>Pendientes</label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="water"><span class="sm-swatch sm-swatch-water"></span>Hidrografía (OSM)</label>
                    <label class="sm-toggle"><input type="checkbox" data-sm-overlay="roads"><span class="sm-swatch sm-swatch-roads"></span>Vías (OSM)</label>
                    <label class="sm-toggle is-disabled" title="Disponible en la fase 2 con Copernicus"><input type="checkbox" disabled><span class="sm-swatch sm-swatch-ndvi"></span>NDVI <small>(próximamente)</small></label>
                </div>

                <div class="sm-legend" data-sm-legend></div>
            </div>
        </aside>

        {{-- Herramientas flotantes --}}
        <nav class="sm-toolbar" aria-label="Herramientas del mapa">
            <button type="button" class="sm-tool" data-sm-toggle="layers" title="Capas"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/></svg><span>Capas</span></button>
            <button type="button" class="sm-tool" data-sm-tool="locate" title="Mi ubicación GPS"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/><circle cx="12" cy="12" r="7"/></svg><span>GPS</span></button>
            <button type="button" class="sm-tool" data-sm-tool="fit" title="Ver toda la finca"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9V4h5M20 9V4h-5M4 15v5h5M20 15v5h-5"/></svg><span>Encuadrar</span></button>
            <span class="sm-toolbar-divider"></span>
            <button type="button" class="sm-tool" data-sm-tool="measure-line" title="Medir distancia"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 17 17 3l4 4L7 21z"/><path d="m7 13 2 2m1-5 2 2m1-5 2 2"/></svg><span>Distancia</span></button>
            <button type="button" class="sm-tool" data-sm-tool="measure-area" title="Medir área"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7 12 3l8 5-2 10-10 3z"/></svg><span>Área</span></button>
            <button type="button" class="sm-tool" data-sm-tool="profile" title="Perfil de elevación"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m3 18 5-8 4 5 3-4 6 7z"/></svg><span>Perfil</span></button>
            <button type="button" class="sm-tool" data-sm-tool="soil" title="Analizar suelo en un punto"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 14h18M3 18h18M7 10c0-3 2-6 5-6s5 3 5 6"/></svg><span>Suelo</span></button>
            <button type="button" class="sm-tool" data-sm-tool="pick-parcel" title="Consultar predio en un punto"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21s-7-6.2-7-12a7 7 0 0 1 14 0c0 5.8-7 12-7 12z"/><circle cx="12" cy="9" r="2.5"/></svg><span>Predio</span></button>
        </nav>

        {{-- Panel lateral de la finca --}}
        <aside class="sm-panel sm-side" data-sm-side>
            <button type="button" class="sm-sheet-handle" data-sm-sheet-handle aria-label="Expandir panel"></button>
            <div class="sm-tabs" role="tablist">
                <button type="button" role="tab" class="is-active" data-sm-tab="summary">Resumen</button>
                <button type="button" role="tab" data-sm-tab="boundary">Lindero</button>
                <button type="button" role="tab" data-sm-tab="paddocks">Potreros</button>
                <button type="button" role="tab" data-sm-tab="landmarks">Infraestructura</button>
                <button type="button" role="tab" data-sm-tab="analysis">Análisis</button>
            </div>

            <section class="sm-tab-panel is-active" data-sm-panel="summary">
                <div data-sm-summary></div>
            </section>

            <section class="sm-tab-panel" data-sm-panel="boundary">
                <div class="sm-notice">
                    <strong>Lindero de referencia</strong>
                    Un polígono dibujado, importado o tomado del catastro público no es un levantamiento topográfico ni un lindero jurídico certificado.
                </div>
                <div data-sm-boundary-info></div>
                @if ($canManageMap)
                    <div class="sm-actions" data-sm-boundary-actions>
                        <button type="button" class="button button-small" data-sm-action="draw-boundary">✏️ Dibujar lindero</button>
                        <button type="button" class="button button-secondary button-small" data-sm-action="edit-boundary">Editar vértices</button>
                        <label class="button button-secondary button-small sm-file-button">📂 Importar GeoJSON<input type="file" accept=".geojson,.json,application/geo+json,application/json" data-sm-import hidden></label>
                        <button type="button" class="button button-danger button-small" data-sm-action="delete-boundary">Eliminar lindero</button>
                    </div>
                    <div class="sm-edit-bar" data-sm-edit-bar hidden>
                        <span data-sm-edit-label>Arrastra los vértices. Clic derecho sobre un vértice para borrarlo.</span>
                        <div>
                            <button type="button" class="button button-small" data-sm-action="save-edit">Guardar</button>
                            <button type="button" class="button button-secondary button-small" data-sm-action="cancel-edit">Cancelar</button>
                        </div>
                    </div>
                    <label class="sm-field">
                        <span>Matrícula inmobiliaria (opcional)</span>
                        <input class="control" type="text" maxlength="40" data-sm-registration value="{{ $farm->property_registration_number }}" placeholder="Ej.: 140-12345">
                        <small>No es un dato público: escríbelo tal como aparece en el certificado de tradición.</small>
                    </label>
                @endif
                <div data-sm-vertices></div>
            </section>

            <section class="sm-tab-panel" data-sm-panel="paddocks">
                @if ($canManageMap)
                    <div class="sm-actions">
                        <button type="button" class="button button-small" data-sm-action="new-paddock">➕ Nuevo potrero en el mapa</button>
                    </div>
                @endif
                <div data-sm-paddocks></div>
            </section>

            <section class="sm-tab-panel" data-sm-panel="landmarks">
                @if ($canManageMap)
                    <div class="sm-actions sm-landmark-adder">
                        <select class="control" data-no-select2 data-sm-landmark-type aria-label="Tipo de elemento">
                            @foreach ($mapData['landmark_types'] as $type)
                                <option value="{{ $type['key'] }}" data-geometry="{{ $type['geometry'] }}">{{ $type['label'] }} · {{ ['point' => 'punto', 'line' => 'línea', 'polygon' => 'área'][$type['geometry']] }}</option>
                            @endforeach
                        </select>
                        <button type="button" class="button button-small" data-sm-action="new-landmark">Ubicar en el mapa</button>
                    </div>
                @endif
                <div data-sm-landmarks></div>
            </section>

            <section class="sm-tab-panel" data-sm-panel="analysis">
                <div class="sm-analysis-intro">
                    <p>Herramientas de análisis con datos abiertos. Los resultados son estimaciones para planear, no estudios técnicos.</p>
                    <div class="sm-actions">
                        <button type="button" class="button button-secondary button-small" data-sm-tool="profile">⛰️ Perfil de elevación</button>
                        <button type="button" class="button button-secondary button-small" data-sm-tool="soil">🧪 Suelo en un punto</button>
                        <button type="button" class="button button-secondary button-small" data-sm-action="relief">🗻 Relieve de la finca</button>
                    </div>
                </div>
                <div data-sm-analysis></div>
                <div class="sm-sources">
                    <p class="sm-section-label">Fuentes</p>
                    <ul>
                        @foreach ($dataSources as $source)
                            <li><strong>{{ $source['name'] }}</strong> — {{ $source['use'] }} <small>({{ $source['license'] }})</small></li>
                        @endforeach
                    </ul>
                </div>
            </section>
        </aside>

        {{-- Perfil de elevación --}}
        <section class="sm-drawer" data-sm-profile hidden>
            <div class="sm-drawer-head">
                <h3>Perfil de elevación</h3>
                <button type="button" class="sm-icon-button" data-sm-action="close-profile" aria-label="Cerrar perfil">×</button>
            </div>
            <div data-sm-profile-body></div>
        </section>

        <div class="sm-hint" data-sm-hint hidden></div>
        <div class="sm-coordinates" data-sm-coordinates aria-live="off"></div>
    </div>
@endsection
