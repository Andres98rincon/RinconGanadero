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
                        $animalsPerHectare = $paddock->area_hectares > 0 ? $paddock->animals_count / (float) $paddock->area_hectares : null;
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
                                {{ $occupancy === null ? 'Sin límite de capacidad' : $occupancy.' % de la capacidad' }}@if ($animalsPerHectare !== null) · {{ number_format($animalsPerHectare, 1, ',', '.') }} animales/ha @endif
                            </span>
                        </div>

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
