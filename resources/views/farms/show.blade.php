@extends('layouts.app')

@section('title', $farm->name)

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('farms.index') }}">Fincas</a> / {{ $farm->code }}</div>
            <h1>{{ $farm->name }}</h1>
            <p class="page-subtitle">{{ $farm->code }} · {{ $farm->municipality ?: 'Ubicación no especificada' }}{{ $farm->province ? ', ' . $farm->province : '' }}</p>
        </div>
        <div class="detail-actions">
            @can('viewMap', $farm)<a class="button" href="{{ route('farms.map', $farm) }}">🗺️ Mapa inteligente</a>@endcan
            <a class="button button-secondary" href="{{ route('paddocks.index', ['farm_id' => $farm->id]) }}">Ver potreros</a>
            <a class="button button-secondary" href="{{ route('paddocks.create', ['farm_id' => $farm->id]) }}">Agregar potrero</a>
            <a class="button button-secondary" href="{{ route('farms.edit', $farm) }}">Editar finca</a>
            <form method="POST" action="{{ route('farms.destroy', $farm) }}" data-confirm="Archivar esta finca? Solo se pueden archivar fincas sin animales asociados.">
                @csrf
                @method('DELETE')
                <button class="button button-danger" type="submit">Archivar</button>
            </form>
        </div>
    </div>

    <div class="farm-detail-grid">
        <section class="detail-panel">
            <div class="detail-title">
                <div><h2>Datos de la finca</h2><p>Ubicación y datos de contacto.</p></div>
                <span class="tag {{ $farm->status === 'active' ? 'tag-active' : 'tag-muted' }}">{{ \App\Models\Farm::STATUSES[$farm->status] }}</span>
            </div>
            <dl class="detail-list">
                <div class="detail-item"><dt>Extensión</dt><dd>@if ($farm->area_hectares !== null){{ number_format((float) $farm->area_hectares, 2, ',', '.') }} ha ({{ number_format($farm->area_square_meters, 0, ',', '.') }} m²)@else No especificada @endif</dd></div>
                <div class="detail-item"><dt>Animales asignados</dt><dd>{{ number_format($farm->animals_count) }}</dd></div>
                <div class="detail-item"><dt>Dirección</dt><dd>{{ $farm->address ?: 'No especificada' }}</dd></div>
                <div class="detail-item"><dt>Encargado</dt><dd>{{ $farm->manager_name ?: 'Sin asignar' }}</dd></div>
                <div class="detail-item"><dt>Teléfono</dt><dd>{{ $farm->phone ?: 'No registrado' }}</dd></div>
                <div class="detail-item"><dt>Correo</dt><dd>{{ $farm->email ?: 'No registrado' }}</dd></div>
                <div class="detail-item"><dt>Coordenadas</dt><dd>{{ $farm->latitude !== null && $farm->longitude !== null ? $farm->latitude . ', ' . $farm->longitude : 'No registradas' }}</dd></div>
                @if ($farm->notes)
                    <div class="detail-item farm-notes"><dt>Notas</dt><dd>{{ $farm->notes }}</dd></div>
                @endif
            </dl>
        </section>
        @php
            $canEditMap = auth()->user()->can('manageMap', $farm);
            $mapFeatures = collect();
            if ($farm->hasCoordinates()) {
                $mapFeatures->push(['type' => 'farm', 'name' => $farm->name, 'detail' => 'Sede de la finca', 'lat' => (float) $farm->latitude, 'lng' => (float) $farm->longitude]);
            }
            foreach ($farm->paddocks->filter(fn ($paddock) => $paddock->latitude !== null && $paddock->longitude !== null) as $mappedPaddock) {
                $mapFeatures->push(['type' => 'paddock', 'name' => $mappedPaddock->name, 'detail' => 'Potrero '.$mappedPaddock->code.' · '.$mappedPaddock->animals_count.' '.($mappedPaddock->animals_count === 1 ? 'animal' : 'animales'), 'lat' => (float) $mappedPaddock->latitude, 'lng' => (float) $mappedPaddock->longitude]);
            }
            foreach ($farm->landmarks as $landmark) {
                $mapFeatures->push(['type' => $landmark->type, 'name' => $landmark->name, 'detail' => \App\Models\FarmLandmark::TYPES[$landmark->type].($landmark->paddock ? ' · '.$landmark->paddock->name : ''), 'lat' => (float) $landmark->latitude, 'lng' => (float) $landmark->longitude]);
            }
            $unmappedPaddocks = $farm->paddocks->filter(fn ($paddock) => $paddock->latitude === null || $paddock->longitude === null);
        @endphp
        <section class="detail-panel farm-location-panel" id="mapa-finca">
            <div class="detail-title">
                <div><h2>Mapa de la finca</h2><p>Sede, potreros, bebederos y corrales sobre OpenStreetMap.</p></div>
                @can('farms.view')<a class="button button-secondary button-small" href="{{ route('weather.index', ['farm_id' => $farm->id]) }}">🌦️ Ver clima</a>@endcan
            </div>
            @if ($farm->hasCoordinates())
                <div class="farm-map farm-map-large" data-farm-map data-map-mode="display" data-lat="{{ $farm->latitude }}" data-lng="{{ $farm->longitude }}" data-zoom="15" data-farm-name="{{ $farm->name }}" data-farm-code="{{ $farm->code }}" data-map-features="{{ $mapFeatures->values()->toJson() }}" @if ($canEditMap) data-lat-input="[data-landmark-latitude]" data-lng-input="[data-landmark-longitude]" @endif aria-label="Mapa de {{ $farm->name }}"></div>
                <ul class="map-legend" aria-label="Convenciones del mapa">
                    <li><span class="map-pin map-pin-farm" aria-hidden="true"><span>🏠</span></span> Sede</li>
                    <li><span class="map-pin map-pin-paddock" aria-hidden="true"><span>🌱</span></span> Potrero</li>
                    <li><span class="map-pin map-pin-water_point" aria-hidden="true"><span>💧</span></span> Bebedero</li>
                    <li><span class="map-pin map-pin-corral" aria-hidden="true"><span>🐄</span></span> Corral</li>
                    <li><span class="map-pin map-pin-salt_lick" aria-hidden="true"><span>🧂</span></span> Saladero</li>
                    <li><span class="map-pin map-pin-gate" aria-hidden="true"><span>🚪</span></span> Acceso</li>
                </ul>
            @else
                <div class="empty-state">Esta finca todavía no tiene coordenadas. @if ($canEditMap)<a class="animal-link" href="{{ route('farms.edit', $farm) }}#ubicacion">Agregar ubicación</a>@endif</div>
            @endif
        </section>
    </div>

    @if ($farm->hasCoordinates())
        <section class="detail-panel farm-landmarks-panel" aria-labelledby="farm-landmarks-title">
            <div class="farm-animals-heading">
                <div>
                    <h2 id="farm-landmarks-title">Bebederos, corrales y puntos de la finca</h2>
                    <p>{{ $farm->landmarks->count() }} {{ $farm->landmarks->count() === 1 ? 'punto marcado' : 'puntos marcados' }} · {{ $farm->paddocks->count() - $unmappedPaddocks->count() }} de {{ $farm->paddocks->count() }} potreros ubicados en el mapa.</p>
                </div>
            </div>
            <div class="farm-landmarks-layout">
                @if ($canEditMap)
                    <form class="farm-landmark-form" method="POST" action="{{ route('farms.landmarks.store', $farm) }}">
                        @csrf
                        <div class="form-step">
                            <span class="form-step-number" aria-hidden="true">📍</span>
                            <div><h3>Marcar un punto</h3><p>Haz clic en el mapa donde está el bebedero, corral o acceso.</p></div>
                        </div>
                        <div class="field">
                            <label for="landmark-type">Tipo *</label>
                            <select class="control" id="landmark-type" name="type" required>
                                @foreach (\App\Models\FarmLandmark::TYPES as $value => $label)
                                    <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('type')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="landmark-name">Nombre *</label>
                            <input class="control" id="landmark-name" name="name" maxlength="120" value="{{ old('name') }}" placeholder="Ej. Bebedero del potrero 3" required>
                            @error('name')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="landmark-paddock">Potrero <span class="optional-label">Opcional</span></label>
                            <select class="control" id="landmark-paddock" name="paddock_id">
                                <option value="">Sin potrero</option>
                                @foreach ($farm->paddocks as $paddockOption)
                                    <option value="{{ $paddockOption->id }}" @selected((string) old('paddock_id') === (string) $paddockOption->id)>{{ $paddockOption->code }} · {{ $paddockOption->name }}</option>
                                @endforeach
                            </select>
                            @error('paddock_id')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="farm-landmark-coordinates">
                            <div class="field">
                                <label for="landmark-latitude">Latitud *</label>
                                <input class="control" id="landmark-latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" value="{{ old('latitude') }}" data-landmark-latitude required>
                            </div>
                            <div class="field">
                                <label for="landmark-longitude">Longitud *</label>
                                <input class="control" id="landmark-longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" value="{{ old('longitude') }}" data-landmark-longitude required>
                            </div>
                        </div>
                        @error('latitude')<span class="field-error">{{ $message }}</span>@enderror
                        <div class="field">
                            <label for="landmark-notes">Notas</label>
                            <textarea class="control" id="landmark-notes" name="notes" rows="2" maxlength="1000" placeholder="Capacidad, estado, fuente de agua…">{{ old('notes') }}</textarea>
                        </div>
                        <button class="button button-primary" type="submit">Guardar punto</button>
                    </form>
                @endif

                <div class="farm-landmark-list">
                    @forelse ($farm->landmarks as $landmark)
                        <article class="farm-landmark">
                            <span class="map-pin map-pin-{{ $landmark->type }}" aria-hidden="true"><span>{{ ['water_point' => '💧', 'corral' => '🐄', 'salt_lick' => '🧂', 'gate' => '🚪'][$landmark->type] ?? '📍' }}</span></span>
                            <div>
                                <strong>{{ $landmark->name }}</strong>
                                <span>{{ \App\Models\FarmLandmark::TYPES[$landmark->type] }}{{ $landmark->paddock ? ' · '.$landmark->paddock->name : '' }}</span>
                                @if ($landmark->notes)<small>{{ $landmark->notes }}</small>@endif
                            </div>
                            @if ($canEditMap)
                                <form method="POST" action="{{ route('farms.landmarks.destroy', [$farm, $landmark]) }}" data-confirm="¿Eliminar {{ $landmark->name }} del mapa?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="button button-danger button-small" type="submit">Eliminar</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <div class="empty-state"><strong>Sin puntos marcados.</strong>Marca bebederos, corrales y accesos para ubicarlos rápido en el terreno.</div>
                    @endforelse
                    @if ($unmappedPaddocks->isNotEmpty())
                        <p class="field-hint">Potreros sin ubicar: {{ $unmappedPaddocks->pluck('name')->join(', ', ' y ') }}. Ubícalos desde el formulario de cada potrero.</p>
                    @endif
                </div>
            </div>
        </section>
    @endif

    @can('finance.view')
    <section class="detail-panel farm-expenses-panel">
        <div class="farm-animals-heading">
            <div>
                <h2>Gastos de {{ $farm->name }}</h2>
                <p>Resumen del año {{ $expenseYear }} y evolución mensual de egresos.</p>
            </div>
            <div class="detail-actions">
                @can('reports.view')<a class="button button-secondary" href="{{ route('reports.index', ['report' => 'finance', 'from' => $expenseYear . '-01-01', 'to' => today()->toDateString(), 'farm_id' => $farm->id]) }}">Reporte anual</a>@endcan
                @can('finance.transactions.create')<a class="button button-primary" href="{{ route('finance.transactions.create', ['farm_id' => $farm->id, 'type' => 'expense']) }}">Registrar gasto</a>@endcan
            </div>
        </div>
        <div class="farm-expenses-summary">
            <span>Egresos acumulados en {{ $expenseYear }}</span>
            <strong>${{ number_format((float) $annualExpenses, 2, ',', '.') }}</strong>
        </div>
        <div class="table-wrap">
            <table class="data-table">
                <thead><tr><th>Mes</th><th>Egresos</th></tr></thead>
                <tbody>
                    @foreach ($expenseEvolution as $month)
                        <tr><td>{{ $month['label'] }}</td><td><strong>${{ number_format((float) $month['amount'], 2, ',', '.') }}</strong></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <a class="button button-secondary" href="{{ route('finance.index', ['farm_id' => $farm->id, 'from' => $expenseYear . '-01-01', 'to' => today()->toDateString(), 'type' => 'expense']) }}">Ver historial y filtros de gastos</a>
    </section>
    @endcan

    <div class="section-heading farm-animals-heading">
        <div>
            <h2>Animales en esta finca</h2>
            <p>Inventario asociado a {{ $farm->name }}.</p>
        </div>
        <a class="button button-secondary" href="{{ route('animals.create', ['farm_id' => $farm->id]) }}">Registrar animal aquí</a>
    </div>
    <section class="table-wrap" aria-label="Animales de la finca">
        @if ($animals->isEmpty())
            <div class="empty-state">
                <strong>No hay animales asignados.</strong>
                Registra un animal o asígnalo a esta finca desde su ficha.
            </div>
        @else
            <table class="data-table">
                <thead>
                    <tr><th>Identificación</th><th>Especie / raza</th><th>Sexo</th><th>Potrero / corral</th><th>Estado</th></tr>
                </thead>
                <tbody>
                    @foreach ($animals as $animal)
                        <tr>
                            <td><a class="animal-link" href="{{ route('animals.show', $animal) }}">{{ $animal->ear_tag }}</a><span class="animal-sub">{{ $animal->name ?: 'Sin nombre' }}</span></td>
                            <td>{{ \App\Models\Species::label($animal->species) }}<span class="animal-sub">{{ $animal->breed?->name ?? 'Raza sin especificar' }}</span></td>
                            <td>{{ ['female' => 'Hembra', 'male' => 'Macho', 'unknown' => 'Sin definir'][$animal->sex] ?? 'Sin definir' }}</td>
                            <td>{{ $animal->paddock?->name ?? ($animal->location ?: 'Sin asignar') }}</td>
                            <td><span class="tag {{ $animal->status === 'active' ? 'tag-active' : 'tag-muted' }}">{{ \App\Models\Animal::STATUSES[$animal->status] ?? $animal->status }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pagination">
                <span>Mostrando {{ $animals->firstItem() }}–{{ $animals->lastItem() }} de {{ $animals->total() }}</span>
                {{ $animals->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
@endsection
