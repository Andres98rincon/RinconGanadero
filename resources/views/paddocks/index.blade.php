@extends('layouts.app')

@section('title', 'Potreros y corrales')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Inventario de ubicaciones</div>
            <h1>Potreros y corrales</h1>
            <p class="page-subtitle">Organiza la capacidad y ubicación actual de los animales dentro de cada finca.</p>
        </div>
        <div class="detail-actions">
            <a class="button button-primary" href="{{ route('paddocks.create', ['farm_id' => $filters['farm_id'] ?? '']) }}">Agregar potrero</a>
        </div>
    </div>

    <section class="stats-grid" aria-label="Resumen de potreros">
        <div class="stat" data-icon="🌿"><span class="stat-label">Potreros registrados</span><strong class="stat-value">{{ number_format($stats['paddocks']) }}</strong></div>
        <div class="stat" data-icon="🌿"><span class="stat-label">Potreros activos</span><strong class="stat-value">{{ number_format($stats['active']) }}</strong></div>
        <div class="stat" data-icon="🐄"><span class="stat-label">Animales con potrero asignado</span><strong class="stat-value">{{ number_format($stats['animals']) }}</strong></div>
    </section>

    @php
        $rotationLegend = [
            'ready' => ['Listos para entrar', 'green'],
            'resting' => ['En descanso', 'amber'],
            'occupied' => ['En pastoreo', 'blue'],
            'overdue' => ['Rotar animales', 'red'],
            'free' => ['Libres', 'teal'],
        ];
    @endphp
    <section class="rotation-panel" aria-labelledby="rotation-title">
        <header class="rotation-panel-head">
            <span class="rotation-panel-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M21 12a9 9 0 0 1-15 6.7L3 16M3 12a9 9 0 0 1 15-6.7L21 8"/><path d="M21 3v5h-5M3 21v-5h5"/></svg></span>
            <div>
                <h2 id="rotation-title">Rotación de potreros</h2>
                <p>Días de pastoreo y de descanso según la entrada y salida de los animales.</p>
            </div>
        </header>
        <div class="rotation-legend">
            @foreach ($rotationLegend as $state => [$label, $tone])
                <span class="rotation-chip tone-{{ $tone }}"><b>{{ $rotationCounts[$state] ?? 0 }}</b> {{ $label }}</span>
            @endforeach
        </div>
        @if ($rotationAlerts->isEmpty())
            <p class="rotation-empty">Ningún potrero necesita acción hoy.</p>
        @else
            <ul class="rotation-alerts">
                @foreach ($rotationAlerts as ['paddock' => $alertPaddock, 'status' => $alertStatus])
                    <li class="tone-{{ $alertStatus['tone'] }}">
                        <span class="rotation-alert-icon" aria-hidden="true">
                            @if ($alertStatus['state'] === 'ready')
                                <svg viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></svg>
                            @else
                                <svg viewBox="0 0 24 24"><path d="M12 9v4M12 17h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/></svg>
                            @endif
                        </span>
                        <div>
                            <strong>{{ $alertPaddock->name }} · {{ $alertStatus['label'] }}</strong>
                            <small>
                                {{ $alertPaddock->farm?->name }} ·
                                @if ($alertStatus['state'] === 'ready')
                                    {{ $alertStatus['days'] }} días de descanso (meta {{ $alertStatus['target'] }})
                                @else
                                    {{ $alertStatus['days'] }} días ocupado (máximo {{ $alertStatus['target'] }})
                                @endif
                            </small>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <form class="filter-bar" method="GET" action="{{ route('paddocks.index') }}">
        <select class="filter-control" name="farm_id" aria-label="Filtrar por finca">
            <option value="">Todas las fincas</option>
            @foreach ($farms as $farm)
                <option value="{{ $farm->id }}" @selected((string) ($filters['farm_id'] ?? '') === (string) $farm->id)>{{ $farm->code }} · {{ $farm->name }}</option>
            @endforeach
        </select>
        <select class="filter-control" name="status" aria-label="Filtrar por estado">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Paddock::STATUSES as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <input class="control filter-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Buscar código, potrero o finca" aria-label="Buscar potrero">
        <button class="button button-secondary" type="submit">Filtrar</button>
        <a class="button button-secondary" href="{{ route('paddocks.index') }}">Limpiar</a>
    </form>

    <section class="paddock-collection" aria-label="Listado de potreros">
        @if ($paddocks->isEmpty())
            <div class="table-wrap"><div class="empty-state"><strong>No hay potreros con esos filtros.</strong>Agrega un potrero para organizar la ubicación del ganado.</div></div>
        @else
            <div class="paddock-grid">
                @foreach ($paddocks as $paddock)
                    @php
                        $occupancy = $paddock->capacity ? min(100, (int) round($paddock->animals_count / $paddock->capacity * 100)) : null;
                        $occupancyTone = $occupancy === null ? 'free' : ($occupancy >= 100 ? 'full' : ($occupancy >= 80 ? 'high' : 'ok'));
                        $rotationStatus = $paddock->rotationStatus($paddock->active_animals_count, $today);
                        $stocking = $paddock->stockingRate($paddock->active_animals_count, (float) $paddock->active_weight_kg);
                    @endphp
                    <article class="paddock-card {{ $paddock->status === 'active' ? '' : 'is-inactive' }}" style="--card-index: {{ $loop->index }}">
                        <header class="paddock-card-head">
                            <span class="paddock-card-icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18m6-18v18"/></svg>
                            </span>
                            <div class="paddock-card-title">
                                <h2>{{ $paddock->name }}</h2>
                                <span>{{ $paddock->code }} · {{ $paddock->farm?->name ?? 'Sin finca' }}</span>
                            </div>
                            <span class="tag {{ $paddock->status === 'active' ? 'tag-active' : 'tag-muted' }}">{{ \App\Models\Paddock::STATUSES[$paddock->status] }}</span>
                        </header>

                        <div class="paddock-card-area">
                            <span class="paddock-card-label">Área</span>
                            @if ($paddock->area_hectares !== null)
                                <strong>{{ number_format($paddock->area_square_meters, 0, ',', '.') }} <small>m²</small></strong>
                                <span class="paddock-card-hectares">= {{ number_format((float) $paddock->area_hectares, 2, ',', '.') }} hectáreas</span>
                            @else
                                <strong class="is-empty">Sin medir</strong>
                                <span class="paddock-card-hectares">Edita el potrero para registrar su área</span>
                            @endif
                        </div>

                        <div class="paddock-card-occupancy paddock-tone-{{ $occupancyTone }}">
                            <div class="paddock-card-occupancy-row">
                                <span class="paddock-card-label">Ocupación</span>
                                <strong>{{ number_format($paddock->animals_count) }} <small>/ {{ $paddock->capacity ? number_format($paddock->capacity) : '∞' }} animales</small></strong>
                            </div>
                            <span class="paddock-card-track" role="img" aria-label="{{ $occupancy === null ? 'Sin límite de capacidad' : 'Ocupación del '.$occupancy.' %' }}"><span style="--fill: {{ $occupancy ?? 0 }}%"></span></span>
                            <span class="paddock-card-note">
                                {{ $occupancy === null ? 'Sin límite de capacidad' : $occupancy.' % de la capacidad' }}
                            </span>
                        </div>

                        <div class="paddock-rotation tone-{{ $rotationStatus['tone'] }}">
                            <div class="paddock-rotation-row">
                                <span class="paddock-rotation-badge">{{ $rotationStatus['label'] }}</span>
                                @if ($rotationStatus['days'] !== null)
                                    <strong>{{ $rotationStatus['days'] }} <small>{{ $rotationStatus['days'] === 1 ? 'día' : 'días' }}</small></strong>
                                @endif
                            </div>
                            @if ($rotationStatus['progress'] !== null)
                                <span class="paddock-rotation-track" role="img" aria-label="{{ $rotationStatus['progress'] }} % de la meta"><span style="--fill: {{ $rotationStatus['progress'] }}%"></span></span>
                            @endif
                            <span class="paddock-rotation-note">
                                @switch($rotationStatus['state'])
                                    @case('occupied')
                                        {{ $rotationStatus['date'] ? 'Rotar el '.$rotationStatus['date']->format('d/m/Y').' (máximo '.$rotationStatus['target'].' días)' : 'Sin fecha de entrada registrada' }}
                                        @break
                                    @case('overdue')
                                        Lleva más de {{ $rotationStatus['target'] }} días ocupado; muévelos a un potrero descansado.
                                        @break
                                    @case('resting')
                                        Listo el {{ $rotationStatus['date']->format('d/m/Y') }} · meta de {{ $rotationStatus['target'] }} días de descanso
                                        @break
                                    @case('ready')
                                        Cumplió {{ $rotationStatus['target'] }} días de descanso; el pasto está listo.
                                        @break
                                    @case('free')
                                        Sin animales y sin fecha de salida registrada.
                                        @break
                                    @default
                                        Potrero fuera de uso.
                                @endswitch
                            </span>
                        </div>

                        <dl class="paddock-facts">
                            <div>
                                <dt>Carga animal</dt>
                                <dd>
                                    @if ($stocking['animals_per_hectare'] !== null)
                                        {{ number_format($stocking['animals_per_hectare'], 1, ',', '.') }} <small>animales/ha</small>
                                        @if ($stocking['units_per_hectare'] !== null)<span>{{ number_format($stocking['units_per_hectare'], 2, ',', '.') }} UGG/ha</span>@endif
                                    @else
                                        <span>Registra el área para calcularla</span>
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Fertilización</dt>
                                <dd>{{ $paddock->last_fertilized_at?->format('d/m/Y') ?? '—' }}@if ($paddock->last_fertilized_at)<span>hace {{ (int) $paddock->last_fertilized_at->diffInDays($today) }} días</span>@endif</dd>
                            </div>
                            <div>
                                <dt>Fumigación</dt>
                                <dd>{{ $paddock->last_fumigated_at?->format('d/m/Y') ?? '—' }}@if ($paddock->last_fumigated_at)<span>hace {{ (int) $paddock->last_fumigated_at->diffInDays($today) }} días</span>@endif</dd>
                            </div>
                        </dl>

                        <footer class="paddock-card-actions">
                            <a class="button button-secondary button-small" href="{{ route('paddocks.edit', $paddock) }}">Editar</a>
                            <form method="POST" action="{{ route('paddocks.destroy', $paddock) }}" data-confirm="Archivar este potrero? Solo se pueden archivar potreros sin animales asignados.">
                                @csrf
                                @method('DELETE')
                                <button class="button button-danger button-small" type="submit">Archivar</button>
                            </form>
                        </footer>
                    </article>
                @endforeach
            </div>
            <div class="pagination animal-pagination">
                <span>Mostrando {{ $paddocks->firstItem() }}–{{ $paddocks->lastItem() }} de {{ $paddocks->total() }} potreros</span>
                {{ $paddocks->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
@endsection
