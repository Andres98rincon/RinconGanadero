@extends('layouts.app')

@section('title', 'Especies')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Catálogos del sistema</div>
            <h1>Especies</h1>
            <p class="page-subtitle">Especies que se pueden registrar en el inventario. Cada especie agrupa sus propias razas.</p>
        </div>
        <div class="detail-actions">
            <a class="button button-secondary" href="{{ route('admin.breeds.index') }}">Ver razas</a>
            <a class="button button-primary" href="{{ route('admin.species.create') }}"><span aria-hidden="true">+</span> Nueva especie</a>
        </div>
    </div>

    <section class="species-collection" aria-label="Listado de especies">
        @if ($species->isEmpty())
            <div class="table-wrap"><div class="empty-state"><strong>No hay especies registradas.</strong>Agrega la primera especie para empezar.</div></div>
        @else
            @php
                $speciesLooks = [
                    'bovine' => ['emoji' => '🐄', 'tone' => 'green'],
                    'buffalo' => ['emoji' => '🐃', 'tone' => 'slate'],
                    'horse' => ['emoji' => '🐎', 'tone' => 'amber'],
                    'pig' => ['emoji' => '🐖', 'tone' => 'rose'],
                    'sheep' => ['emoji' => '🐑', 'tone' => 'sky'],
                    'goat' => ['emoji' => '🐐', 'tone' => 'violet'],
                ];
                $totalAnimals = max(1, (int) collect($animalCounts)->sum());
            @endphp
            <div class="species-grid">
                @foreach ($species as $item)
                    @php
                        $animals = (int) ($animalCounts[$item->code] ?? 0);
                        $look = $speciesLooks[$item->code] ?? ['emoji' => '🐾', 'tone' => 'teal'];
                        $share = (int) round($animals / $totalAnimals * 100);
                    @endphp
                    <article class="species-card species-tone-{{ $look['tone'] }}" style="--card-index: {{ $loop->index }}">
                        <header class="species-card-hero">
                            <span class="species-card-emoji" aria-hidden="true">{{ $look['emoji'] }}</span>
                            <div class="species-card-title">
                                <h2>{{ $item->name }}</h2>
                                <span>Código {{ $item->code }}</span>
                            </div>
                        </header>
                        <p class="species-card-description">{{ $item->description ?: 'Sin descripción registrada.' }}</p>
                        <dl class="species-card-stats">
                            <div>
                                <dt>Razas</dt>
                                <dd><a href="{{ route('admin.breeds.index', ['species_id' => $item->id]) }}">{{ number_format($item->breeds_count) }} <small>{{ $item->breeds_count === 1 ? 'raza' : 'razas' }}</small></a></dd>
                            </div>
                            <div>
                                <dt>Animales</dt>
                                <dd>{{ number_format($animals) }} <small>{{ $share }} % del hato</small></dd>
                            </div>
                        </dl>
                        <span class="species-card-share" role="img" aria-label="{{ $share }} % de los animales registrados"><span style="--fill: {{ $share }}%"></span></span>
                        <footer class="species-card-actions">
                            <a class="button button-secondary button-small" href="{{ route('admin.breeds.create', ['species_id' => $item->id]) }}">Agregar raza</a>
                            <a class="button button-secondary button-small" href="{{ route('admin.species.edit', $item) }}">Editar</a>
                            @if ($animals === 0 && $item->breeds_count === 0)
                                <form method="POST" action="{{ route('admin.species.destroy', $item) }}" data-confirm="¿Eliminar la especie {{ $item->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="button button-danger button-small" type="submit">Eliminar</button>
                                </form>
                            @endif
                        </footer>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
    <div class="role-notice permission-note">Una especie solo se puede eliminar cuando no tiene razas ni animales registrados.</div>
@endsection
