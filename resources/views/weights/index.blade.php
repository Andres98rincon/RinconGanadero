@extends('layouts.app')

@section('title', 'Pesajes y crecimiento')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Manejo del hato</div>
            <h1>Pesajes y crecimiento</h1>
            <p class="page-subtitle">Controla la evolución del peso y la ganancia diaria de cada animal.</p>
        </div>
        <div class="page-actions">
            <a class="button button-secondary" href="{{ route('weights.estimate') }}">Calcular peso con cinta</a>
            <a class="button button-primary" href="{{ route('weights.create') }}"><span aria-hidden="true">+</span> Registrar pesaje</a>
        </div>
    </div>

    <section class="stats-grid" aria-label="Resumen de pesajes">
        <div class="stat" data-icon="⚖️"><span class="stat-label">Pesajes del período</span><strong class="stat-value">{{ number_format((int) $stats->record_count) }}</strong></div>
        <div class="stat" data-icon="🐄"><span class="stat-label">Animales pesados</span><strong class="stat-value">{{ number_format((int) $stats->animal_count) }}</strong></div>
        <div class="stat" data-icon="⚖️"><span class="stat-label">Peso promedio registrado</span><strong class="stat-value">{{ number_format((float) $stats->average_weight, 2, ',', '.') }}<span class="stat-note">kg · {{ \App\Services\WeightUnits::arrobasLabel($stats->average_weight) }}</span></strong></div>
        <div class="stat" data-icon="⚖️"><span class="stat-label">Mayor peso registrado</span><strong class="stat-value">{{ number_format((float) $stats->maximum_weight, 2, ',', '.') }}<span class="stat-note">kg · {{ \App\Services\WeightUnits::arrobasLabel($stats->maximum_weight) }}</span></strong></div>
    </section>

    <form class="filter-bar" method="GET" action="{{ route('weights.index') }}">
        <div class="field">
            <label for="from">Desde</label>
            <input class="control" id="from" type="date" name="from" value="{{ $filters['from'] }}" max="{{ today()->toDateString() }}" required>
        </div>
        <div class="field">
            <label for="to">Hasta</label>
            <input class="control" id="to" type="date" name="to" value="{{ $filters['to'] }}" max="{{ today()->toDateString() }}" required>
        </div>
        <select class="filter-control" name="farm_id" aria-label="Filtrar por finca">
            <option value="">Todas las fincas</option>
            @foreach ($farms as $farm)
                <option value="{{ $farm->id }}" @selected((string) ($filters['farm_id'] ?? '') === (string) $farm->id)>{{ $farm->code }} · {{ $farm->name }}</option>
            @endforeach
        </select>
        <select class="filter-control" name="species" aria-label="Filtrar por especie">
            <option value="">Todas las especies</option>
            @foreach ($speciesOptions as $value => $label)
                <option value="{{ $value }}" @selected(($filters['species'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select class="filter-control" name="animal_id" aria-label="Filtrar por animal" data-searchable-select data-placeholder="Todos los animales" data-allow-clear="true">
            <option value="">Todos los animales</option>
            @foreach ($animalOptions as $animalOption)
                <option value="{{ $animalOption->id }}" @selected((string) ($filters['animal_id'] ?? '') === (string) $animalOption->id)>{{ $animalOption->name ? $animalOption->name.' · ' : '' }}{{ $animalOption->ear_tag }}</option>
            @endforeach
        </select>
        <button class="button button-secondary" type="submit">Filtrar</button>
        <a class="button button-secondary" href="{{ route('weights.index') }}">Limpiar</a>
    </form>

    <div class="section-heading farm-animals-heading">
        <div>
            <h2>Historial de pesajes</h2>
            <p>La variación se compara con el pesaje anterior; si no existe, usa el peso al nacer registrado.</p>
        </div>
    </div>
    <section class="weigh-collection" aria-label="Historial de peso y crecimiento">
        @if ($records->isEmpty())
            <div class="table-wrap">
                <div class="empty-state">
                    <strong>Sin pesajes para los filtros seleccionados.</strong>
                    Registra un pesaje o amplía el período para consultar el crecimiento.
                </div>
            </div>
        @else
            <div class="weigh-grid">
                @foreach ($records as $record)
                    @php
                        $trend = $record->weight_change_kg === null ? 'flat' : ((float) $record->weight_change_kg > 0 ? 'up' : ((float) $record->weight_change_kg < 0 ? 'down' : 'flat'));
                    @endphp
                    <article class="weigh-card weigh-trend-{{ $trend }}" style="--card-index: {{ $loop->index }}">
                        <header class="weigh-card-head">
                            <span class="weigh-card-date" title="Fecha del pesaje">
                                <strong>{{ $record->event_date->format('d') }}</strong>
                                <small>{{ $record->event_date->format('m/Y') }}</small>
                            </span>
                            <div class="weigh-card-animal">
                                <a class="animal-link" href="{{ route('animals.show', $record->animal) }}">{{ $record->animal->ear_tag }}</a>
                                <span>{{ $record->animal->name ?: 'Sin nombre' }} · {{ $speciesOptions[$record->animal->species] ?? 'Otro' }}</span>
                                <span class="weigh-card-farm">{{ $record->animal->farm?->name ?? 'Sin finca asignada' }}</span>
                            </div>
                        </header>

                        <div class="weigh-card-main">
                            <div class="weigh-card-weight">
                                <span class="weigh-card-label">Peso medido</span>
                                <strong>{{ number_format((float) $record->weight_kg, 2, ',', '.') }} <small>kg</small></strong>
                                <x-arrobas :kg="$record->weight_kg" />
                            </div>
                            @if ($record->weight_change_kg !== null)
                                <span class="weigh-card-change">
                                    <span aria-hidden="true">{{ $trend === 'up' ? '▲' : ($trend === 'down' ? '▼' : '■') }}</span>
                                    {{ $record->weight_change_kg > 0 ? '+' : '' }}{{ number_format((float) $record->weight_change_kg, 2, ',', '.') }} kg
                                </span>
                            @else
                                <span class="weigh-card-change">Primer registro</span>
                            @endif
                        </div>

                        <dl class="weigh-card-meta">
                            <div>
                                <dt>Peso previo</dt>
                                <dd>
                                    @if ($record->previous_weight_kg !== null)
                                        {{ number_format((float) $record->previous_weight_kg, 2, ',', '.') }} kg ({{ \App\Services\WeightUnits::arrobasLabel($record->previous_weight_kg) }})
                                        <small>{{ $record->previous_event_date ? \Illuminate\Support\Carbon::parse($record->previous_event_date)->format('d/m/Y') : 'Peso al nacer' }}</small>
                                    @else
                                        —
                                    @endif
                                </dd>
                            </div>
                            <div>
                                <dt>Ganancia diaria</dt>
                                <dd>{{ $record->average_daily_gain !== null ? number_format((float) $record->average_daily_gain, 3, ',', '.') . ' kg/día' : '—' }}</dd>
                            </div>
                        </dl>

                        @if ($record->description)
                            <p class="weigh-card-note">{{ \Illuminate\Support\Str::limit($record->description, 90) }}</p>
                        @endif
                    </article>
                @endforeach
            </div>
            <div class="pagination animal-pagination">
                <span>Mostrando {{ $records->firstItem() }}–{{ $records->lastItem() }} de {{ $records->total() }}</span>
                {{ $records->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
@endsection
