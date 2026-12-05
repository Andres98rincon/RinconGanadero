@extends('layouts.app')

@section('title', 'Fincas')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Administración ganadera</div>
            <h1>Fincas</h1>
            <p class="page-subtitle">Ubicaciones, capacidad y animales asociados a cada explotación.</p>
        </div>
        <a class="button button-primary" href="{{ route('farms.create') }}"><span aria-hidden="true">+</span> Registrar finca</a>
    </div>

    <section class="stats-grid" aria-label="Resumen de fincas">
        <div class="stat" data-icon="🏡"><span class="stat-label">Fincas registradas</span><strong class="stat-value">{{ number_format($stats['total']) }}</strong></div>
        <div class="stat" data-icon="🏡"><span class="stat-label">Fincas activas</span><strong class="stat-value">{{ number_format($stats['active']) }}</strong></div>
        <div class="stat" data-icon="🐄"><span class="stat-label">Animales asignados</span><strong class="stat-value">{{ number_format($stats['animals']) }}</strong></div>
        <div class="stat" data-icon="📐"><span class="stat-label">Extensión activa</span><strong class="stat-value">{{ number_format((float) $stats['area'], 2, ',', '.') }} ha</strong><span class="stat-note">{{ number_format((float) $stats['area'] * 10000, 0, ',', '.') }} m²</span></div>
    </section>

    <form class="filter-bar" method="GET" action="{{ route('farms.index') }}">
        <input class="control filter-search" type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Buscar por finca, código, municipio o encargado" aria-label="Buscar fincas">
        <select class="filter-control" name="status" aria-label="Filtrar por estado">
            <option value="">Todos los estados</option>
            @foreach ($statusOptions as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="button button-secondary" type="submit">Filtrar</button>
        @if ($filters)
            <a class="button button-secondary" href="{{ route('farms.index') }}">Limpiar</a>
        @endif
    </form>

    <section class="species-collection" aria-label="Fincas registradas">
        @if ($farms->isEmpty())
            <div class="table-wrap">
                <x-empty-state icon="🏡" :variant="$filters ? 'search' : 'module'" :title="$filters ? 'No encontramos fincas' : 'Todavía no hay fincas registradas'" :description="$filters ? 'Prueba con otros datos de búsqueda.' : 'Registra una finca para comenzar a organizar tus animales por ubicación.'" :action-url="$filters ? null : route('farms.create')" :action-label="$filters ? null : 'Registrar primera finca'" />
            </div>
        @else
            @php($farmTones = ['green', 'sky', 'amber', 'violet', 'teal', 'rose', 'slate'])
            <div class="species-grid">
                @foreach ($farms as $farm)
                    <article class="species-card farm-card species-tone-{{ $farm->status === 'active' ? $farmTones[$farm->id % count($farmTones)] : 'slate' }}" style="--card-index: {{ $loop->index }}">
                        <a class="species-card-hero farm-card-hero" href="{{ route('farms.show', $farm) }}">
                            <span class="species-card-emoji" aria-hidden="true">🏡</span>
                            <div class="species-card-title">
                                <h2>{{ $farm->name }}</h2>
                                <span>{{ $farm->code }}</span>
                            </div>
                            <span class="tag farm-card-status {{ $farm->status === 'active' ? 'tag-active' : 'tag-muted' }}">{{ $statusOptions[$farm->status] }}</span>
                        </a>
                        <ul class="farm-card-facts">
                            <li><span class="farm-fact-icon" aria-hidden="true">📍</span><span><small>Ubicación</small>{{ $farm->municipality ?: 'Sin municipio' }}{{ $farm->province ? ', '.$farm->province : '' }}</span></li>
                            <li><span class="farm-fact-icon" aria-hidden="true">👤</span><span><small>Encargado</small>{{ $farm->manager_name ?: 'Sin asignar' }}</span></li>
                        </ul>
                        <dl class="species-card-stats farm-card-stats">
                            <div>
                                <dt><span aria-hidden="true">🐄</span> Animales</dt>
                                <dd><a href="{{ route('animals.index', ['farm_id' => $farm->id]) }}">{{ number_format($farm->animals_count) }}</a><small>activos</small></dd>
                            </div>
                            <div>
                                <dt><span aria-hidden="true">🌿</span> Potreros</dt>
                                <dd><a href="{{ route('paddocks.index', ['farm_id' => $farm->id]) }}">{{ number_format($farm->paddocks_count) }}</a><small>registrados</small></dd>
                            </div>
                            <div class="farm-card-area">
                                <dt><span aria-hidden="true">📐</span> Extensión</dt>
                                @if ($farm->area_hectares !== null)
                                    <dd>{{ number_format($farm->area_square_meters, 0, ',', '.') }} <small class="farm-inline-unit">m²</small><small>= {{ number_format((float) $farm->area_hectares, 2, ',', '.') }} hectáreas</small></dd>
                                @else
                                    <dd class="is-empty">Sin medir<small>Edita la finca para registrar el área</small></dd>
                                @endif
                            </div>
                        </dl>
                        <footer class="species-card-actions">
                            <a class="button button-secondary button-small" href="{{ route('farms.show', $farm) }}">Ver finca</a>
                            @can('viewMap', $farm)
                                <a class="button button-secondary button-small" href="{{ route('farms.map', $farm) }}">🗺️ Mapa</a>
                            @endcan
                            <a class="button button-secondary button-small" href="{{ route('farms.edit', $farm) }}">Editar</a>
                        </footer>
                    </article>
                @endforeach
            </div>
            <div class="pagination">
                <span>Mostrando {{ $farms->firstItem() }}–{{ $farms->lastItem() }} de {{ $farms->total() }}</span>
                {{ $farms->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
@endsection
