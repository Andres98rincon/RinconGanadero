<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reporte cartográfico · {{ $farm->name }}</title>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <style>
        @page { size: A4; margin: 14mm 12mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #eef2ee; color: #1f2b25; font: 12px/1.5 'Segoe UI', system-ui, sans-serif; }
        .sheet { max-width: 900px; margin: 24px auto; padding: 32px 36px; background: #fff; box-shadow: 0 10px 40px rgb(0 0 0 / 10%); }
        .toolbar { position: sticky; top: 0; z-index: 2000; display: flex; justify-content: center; gap: 10px; padding: 12px; background: #183d32; }
        .toolbar button, .toolbar a { padding: 9px 16px; border: 0; border-radius: 8px; background: #f2b178; color: #183d32; cursor: pointer; font: 700 13px system-ui; text-decoration: none; }
        .toolbar a { background: rgb(255 255 255 / 14%); color: #fff; }
        header { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; padding-bottom: 14px; border-bottom: 3px solid #183d32; }
        header h1 { margin: 0; color: #183d32; font-size: 24px; }
        header p { margin: 2px 0 0; color: #5d6b63; }
        .brand { color: #d65b35; font-size: 11px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; }
        h2 { margin: 22px 0 8px; color: #183d32; font-size: 15px; break-after: avoid; }
        #report-map { height: 430px; margin-top: 16px; border: 1px solid #d5ded5; border-radius: 8px; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .stat { padding: 10px; border: 1px solid #dfe6df; border-radius: 8px; }
        .stat span { display: block; color: #6b7a71; font-size: 10.5px; }
        .stat strong { color: #183d32; font-size: 15px; }
        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th, td { padding: 5px 7px; border-bottom: 1px solid #e3e9e3; text-align: left; }
        th { background: #f3f7f2; color: #4d5c53; }
        td.num { font-variant-numeric: tabular-nums; text-align: right; }
        .notice { margin-top: 12px; padding: 10px 12px; border: 1px solid #f1d6a8; border-radius: 8px; background: #fff8ec; color: #6f4a10; }
        .swatch { display: inline-block; width: 10px; height: 10px; margin-right: 5px; border-radius: 3px; vertical-align: -1px; }
        footer { margin-top: 22px; padding-top: 10px; border-top: 1px solid #dfe6df; color: #6b7a71; font-size: 10.5px; }
        footer ul { margin: 4px 0 0; padding-left: 16px; }
        .avoid-break { break-inside: avoid; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { max-width: none; margin: 0; padding: 0; box-shadow: none; }
            #report-map { height: 115mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">🖨️ Imprimir o guardar como PDF</button>
        <a href="{{ route('farms.map', $farm) }}">Volver al mapa</a>
    </div>
    @php
        $boundary = $mapData['boundary'];
        $stats = $mapData['stats'];
        $number = fn ($value, $decimals = 0) => number_format((float) $value, $decimals, ',', '.');
        $reportPayload = ['map' => $mapData, 'base' => $baseLayers[0], 'gridUrl' => route('farms.map.terrain.grid', $farm)];
    @endphp
    <main class="sheet">
        <header>
            <div>
                <div class="brand">{{ config('app.name') }} · Reporte cartográfico</div>
                <h1>{{ $farm->name }}</h1>
                <p>{{ $farm->code }} · {{ $farm->municipality ?: 'Municipio no registrado' }}{{ $farm->province ? ', '.$farm->province : '' }}</p>
            </div>
            <p>Generado el {{ $generatedAt->format('d/m/Y H:i') }}<br>por {{ auth()->user()->name }}</p>
        </header>

        <div id="report-map" aria-label="Mapa de la finca"></div>

        <h2>Resumen</h2>
        <div class="grid">
            <div class="stat"><span>Área del lindero</span><strong>{{ $boundary ? $number($boundary['measurements']['area_hectares'], 2).' ha' : '—' }}</strong></div>
            <div class="stat"><span>Área en m²</span><strong>{{ $boundary ? $number($boundary['measurements']['area_m2']) : '—' }}</strong></div>
            <div class="stat"><span>Perímetro</span><strong>{{ $boundary ? $number($boundary['measurements']['perimeter_m'], 1).' m' : '—' }}</strong></div>
            <div class="stat"><span>Potreros mapeados</span><strong>{{ $stats['mapped_paddocks'] }}/{{ $stats['paddocks'] }}</strong></div>
            <div class="stat"><span>Animales en potreros</span><strong>{{ $number($stats['animals_in_paddocks']) }}</strong></div>
            <div class="stat"><span>Infraestructura</span><strong>{{ $stats['landmarks'] }}</strong></div>
            <div class="stat"><span>Número predial</span><strong style="font-size:10.5px">{{ $farm->cadastral_code ?: 'No vinculado' }}</strong></div>
            <div class="stat"><span>Matrícula inmobiliaria</span><strong style="font-size:12px">{{ $farm->property_registration_number ?: 'No registrada' }}</strong></div>
        </div>

        @if ($boundary)
            <div class="notice avoid-break">
                <strong>Origen del lindero: {{ $boundary['source_label'] }}.</strong>
                {{ $boundary['is_official_reference'] ? 'Polígono tomado de la base catastral pública del IGAC como referencia.' : 'Delimitación aproximada.' }}
                Este documento no es un levantamiento topográfico ni certifica linderos jurídicos. Las áreas son geodésicas calculadas sobre el polígono.
            </div>

            <h2>Vértices del lindero</h2>
            <table>
                <thead><tr><th>#</th><th>Latitud</th><th>Longitud</th><th class="num">Lado hasta el siguiente vértice</th></tr></thead>
                <tbody>
                    @foreach ($boundary['measurements']['vertices'] as $vertex)
                        <tr><td>{{ $vertex['polygon'] > 1 ? $vertex['polygon'].'.' : '' }}{{ $vertex['number'] }}</td><td>{{ number_format($vertex['latitude'], 6, '.', '') }}</td><td>{{ number_format($vertex['longitude'], 6, '.', '') }}</td><td class="num">{{ $number($vertex['side_length_m'], 2) }} m</td></tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="notice">La finca no tiene lindero registrado en el mapa.</div>
        @endif

        <h2>Potreros</h2>
        @if (count($mapData['paddocks']))
            <table>
                <thead><tr><th>Código</th><th>Potrero</th><th class="num">Área</th><th class="num">Animales</th><th class="num">Capacidad</th><th>Estado</th></tr></thead>
                <tbody>
                    @foreach ($mapData['paddocks'] as $paddock)
                        <tr>
                            <td><span class="swatch" style="background: {{ $paddock['color'] }}"></span>{{ $paddock['code'] }}</td>
                            <td>{{ $paddock['name'] }}{{ $paddock['outside_farm'] ? ' (fuera del lindero, autorizado)' : '' }}</td>
                            <td class="num">{{ $paddock['area_m2'] ? $number($paddock['area_m2'] / 10000, 2).' ha' : 'Sin polígono' }}</td>
                            <td class="num">{{ $paddock['animals_count'] }}</td>
                            <td class="num">{{ $paddock['capacity'] ?? '—' }}</td>
                            <td>{{ ['occupied' => 'Ocupado', 'resting' => 'En descanso', 'inactive' => 'Inactivo'][$paddock['occupancy_status']] }}{{ $paddock['occupied_days'] !== null ? ' · '.$paddock['occupied_days'].' días' : '' }}{{ $paddock['rest_days'] !== null ? ' · '.$paddock['rest_days'].' días' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p>No hay potreros registrados.</p>
        @endif

        <h2>Infraestructura</h2>
        @if (count($mapData['landmarks']))
            <table>
                <thead><tr><th>Tipo</th><th>Nombre</th><th>Potrero</th><th>Ubicación</th><th class="num">Medida</th></tr></thead>
                <tbody>
                    @foreach ($mapData['landmarks'] as $landmark)
                        <tr>
                            <td>{{ $landmark['type_label'] }}</td>
                            <td>{{ $landmark['name'] }}</td>
                            <td>{{ $landmark['paddock'] ?? '—' }}</td>
                            <td>{{ number_format($landmark['latitude'], 6, '.', '') }}, {{ number_format($landmark['longitude'], 6, '.', '') }}</td>
                            <td class="num">{{ $landmark['length_m'] ? $number($landmark['length_m'], 1).' m' : ($landmark['area_m2'] ? $number($landmark['area_m2']).' m²' : '—') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <p>No hay infraestructura registrada.</p>
        @endif

        <h2>Topografía</h2>
        <div id="report-terrain"><p>Consultando el modelo de elevación…</p></div>

        <footer class="avoid-break">
            <strong>Fuentes y licencias</strong>
            <ul>
                @foreach ($dataSources as $source)
                    <li>{{ $source['name'] }} — {{ $source['use'] }} ({{ $source['license'] }})</li>
                @endforeach
                <li>Mapa base: {{ $baseLayers[0]['label'] }} ({{ $baseLayers[0]['license'] }})</li>
            </ul>
        </footer>
    </main>

    <script type="application/json" id="report-data">@json($reportPayload)</script>
    <script>
        (() => {
            const { map: data, base, gridUrl } = JSON.parse(document.getElementById('report-data').textContent);
            const map = L.map('report-map', { zoomControl: false, attributionControl: true });
            L.tileLayer(base.url, { maxZoom: 19, maxNativeZoom: base.max_native_zoom, attribution: base.attribution, crossOrigin: true }).addTo(map);
            const group = L.featureGroup().addTo(map);

            if (data.boundary) {
                L.geoJSON(data.boundary.geometry, { style: { color: '#f2b178', weight: 3, fillOpacity: 0.05, dashArray: data.boundary.is_official_reference ? null : '8 6' } }).addTo(group);
            }
            data.paddocks.filter((paddock) => paddock.geometry).forEach((paddock) => {
                L.geoJSON(paddock.geometry, { style: { color: paddock.color, weight: 2, fillColor: paddock.color, fillOpacity: 0.35 } })
                    .bindTooltip(document.createTextNode(paddock.code), { permanent: true, direction: 'center' }).addTo(group);
            });
            data.landmarks.forEach((landmark) => {
                L.geoJSON(landmark.geometry, {
                    pointToLayer: (feature, latlng) => L.circleMarker(latlng, { radius: 5, color: '#fff', weight: 2, fillColor: '#183d32', fillOpacity: 1 }),
                    style: { color: '#2f7fb5', weight: 3 },
                }).addTo(group);
            });

            const bounds = group.getBounds();
            if (bounds.isValid()) {
                map.fitBounds(bounds, { padding: [20, 20], maxZoom: 17 });
            } else if (data.farm.latitude !== null) {
                map.setView([data.farm.latitude, data.farm.longitude], 15);
            } else {
                map.setView([4.6, -74.1], 6);
            }

            const terrain = document.getElementById('report-terrain');
            const format = (value, decimals = 0) => Number(value ?? 0).toLocaleString('es-CO', { minimumFractionDigits: decimals, maximumFractionDigits: decimals });
            fetch(gridUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then((response) => response.ok ? response.json() : Promise.reject(response))
                .then((grid) => {
                    const classes = {};
                    grid.cells.forEach((cell) => { classes[cell.slope_class.label] = (classes[cell.slope_class.label] ?? 0) + 1; });
                    terrain.innerHTML = `<div class="grid">
                        <div class="stat"><span>Elevación mínima</span><strong>${format(grid.min_m)} m</strong></div>
                        <div class="stat"><span>Elevación máxima</span><strong>${format(grid.max_m)} m</strong></div>
                        <div class="stat"><span>Desnivel</span><strong>${format(grid.max_m - grid.min_m)} m</strong></div>
                        <div class="stat"><span>Resolución del modelo</span><strong>~${grid.resolution_m} m</strong></div>
                    </div>
                    <table style="margin-top:8px"><thead><tr><th>Clase de pendiente</th><th class="num">Proporción del área analizada</th></tr></thead><tbody>
                    ${Object.entries(classes).map(([label, count]) => `<tr><td>${label}</td><td class="num">${Math.round(count / grid.cells.length * 100)} %</td></tr>`).join('')}
                    </tbody></table><p>Modelo: ${grid.model}. Valores de referencia; no reemplazan un levantamiento topográfico.</p>`;
                })
                .catch(() => { terrain.innerHTML = '<p>No fue posible consultar el modelo de elevación en este momento.</p>'; });
        })();
    </script>
</body>
</html>
