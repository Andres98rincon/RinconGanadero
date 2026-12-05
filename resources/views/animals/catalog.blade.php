@extends('layouts.app')

@section('title', 'Catálogo del hato')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('animals.index') }}">Inventario</a> / Catálogo</div>
            <h1>Catálogo del hato</h1>
            <p class="page-subtitle">Cada animal activo en una página de revista, con su foto principal y su galería de desarrollo.</p>
        </div>
        <div class="page-actions">
            <button class="button button-secondary" type="button" onclick="window.print()"><span aria-hidden="true">🖨️</span> Imprimir</button>
        </div>
    </div>

    <form class="filter-bar" method="GET" action="{{ route('animals.catalog') }}">
        <select class="filter-control" name="farm_id" aria-label="Filtrar por finca" data-searchable-select data-placeholder="Todas las fincas" data-allow-clear="true">
            <option value="">Todas las fincas</option>
            @foreach ($farms as $farm)
                <option value="{{ $farm->id }}" @selected((string) ($filters['farm_id'] ?? '') === (string) $farm->id)>{{ $farm->name }}</option>
            @endforeach
        </select>
        <select class="filter-control" name="species" aria-label="Filtrar por especie" data-searchable-select data-placeholder="Todas las especies" data-allow-clear="true">
            <option value="">Todas las especies</option>
            @foreach ($speciesOptions as $value => $label)
                <option value="{{ $value }}" @selected(($filters['species'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <select class="filter-control" name="sex" aria-label="Filtrar por sexo">
            <option value="">Hembras y machos</option>
            <option value="female" @selected(($filters['sex'] ?? '') === 'female')>Hembras</option>
            <option value="male" @selected(($filters['sex'] ?? '') === 'male')>Machos</option>
        </select>
        <button class="button button-secondary" type="submit">Filtrar</button>
        @if ($filters)
            <a class="button button-secondary" href="{{ route('animals.catalog') }}">Limpiar</a>
        @endif
    </form>

    @if ($animals->isEmpty())
        <div class="table-wrap">
            <x-empty-state icon="📖" variant="search" title="El catálogo está vacío" description="No hay animales activos con esos filtros. Agrega fotos a tus animales para lucir el catálogo." />
        </div>
    @else
        @php
            $purposeLabels = ['dairy' => 'Leche', 'meat' => 'Carne', 'breeding' => 'Reproducción', 'dual' => 'Doble propósito', 'work' => 'Trabajo', 'other' => 'Otro'];
            $sexLabels = ['female' => 'Hembra', 'male' => 'Macho', 'unknown' => 'Sin definir'];
        @endphp
        <section class="magazine" data-magazine aria-roledescription="catálogo" aria-label="Catálogo de animales">
            <div class="magazine-toolbar">
                <button class="magazine-nav" type="button" data-magazine-prev aria-label="Página anterior">‹</button>
                <span class="magazine-counter" data-magazine-counter aria-live="polite">Portada</span>
                <button class="magazine-nav" type="button" data-magazine-next aria-label="Página siguiente">›</button>
            </div>

            <div class="magazine-track" data-magazine-track tabindex="0">
                <article class="magazine-page magazine-cover" aria-label="Portada">
                    <div class="magazine-cover-inner">
                        <span class="magazine-kicker">Edición {{ now()->translatedFormat('F Y') }}</span>
                        <h2>El Hato</h2>
                        <p>Catálogo de {{ $animals->total() }} {{ $animals->total() === 1 ? 'animal activo' : 'animales activos' }}{{ isset($filters['farm_id']) ? ' · '.$farms->firstWhere('id', $filters['farm_id'])?->name : '' }}</p>
                        <div class="magazine-cover-mosaic" aria-hidden="true">
                            @foreach ($animals->take(6) as $coverAnimal)
                                @php
                                    $coverPhoto = $coverAnimal->getFirstMedia('photo');
                                @endphp
                                @if ($coverPhoto)
                                    <img src="{{ $coverPhoto->getAvailableUrl(['thumb', 'optimized']) }}" alt="" loading="lazy">
                                @else
                                    <span>{{ \Illuminate\Support\Str::of($coverAnimal->name ?: $coverAnimal->ear_tag)->substr(0, 2)->upper() }}</span>
                                @endif
                            @endforeach
                        </div>
                        <span class="magazine-cover-hint">Desliza o usa las flechas para pasar las páginas →</span>
                    </div>
                </article>

                @foreach ($animals as $animal)
                    @php
                        $mainPhoto = $animal->getFirstMedia('photo');
                        $developmentPhotos = $animal->developmentPhotos();
                        $pageNumber = ($animals->firstItem() ?? 1) + $loop->index;
                    @endphp
                    <article class="magazine-page magazine-spread" aria-label="{{ $animal->name ?: $animal->ear_tag }}">
                        <figure class="magazine-photo">
                            @if ($mainPhoto)
                                <a href="{{ $mainPhoto->getAvailableUrl(['optimized']) }}" data-lightbox="catalog-{{ $animal->id }}" data-caption="{{ $animal->name ?: $animal->ear_tag }}">
                                    <img class="magazine-photo-backdrop" src="{{ $mainPhoto->getAvailableUrl(['thumb', 'optimized']) }}" alt="" aria-hidden="true" loading="lazy">
                                    <img class="magazine-photo-main" src="{{ $mainPhoto->getAvailableUrl(['optimized']) }}" alt="Foto de {{ $animal->ear_tag }}" loading="lazy" decoding="async">
                                </a>
                            @else
                                <div class="magazine-photo-empty"><span aria-hidden="true">📷</span>Sin foto principal</div>
                            @endif
                            <figcaption>Nº {{ str_pad((string) $pageNumber, 2, '0', STR_PAD_LEFT) }}</figcaption>
                        </figure>

                        <div class="magazine-copy">
                            <span class="magazine-kicker">{{ \App\Models\Species::label($animal->species) }} · {{ $animal->breed?->name ?? 'Raza sin especificar' }}</span>
                            <h2>{{ $animal->name ?: $animal->ear_tag }}</h2>
                            <p class="magazine-tagline">
                                <span class="magazine-sex magazine-sex-{{ $animal->sex }}"><x-sex-icon :sex="$animal->sex" /> {{ $sexLabels[$animal->sex] ?? 'Sin definir' }}</span>
                                Arete {{ $animal->ear_tag }}
                            </p>

                            <dl class="magazine-facts">
                                <div><dt>Edad</dt><dd>{{ $animal->formatted_age ?? 'Sin fecha' }}</dd></div>
                                <div><dt>Peso actual</dt><dd>{{ $animal->current_weight_kg ? number_format((float) $animal->current_weight_kg, 1, ',', '.').' kg' : '—' }}<x-arrobas :kg="$animal->current_weight_kg" /></dd></div>
                                <div><dt>Propósito</dt><dd>{{ $purposeLabels[$animal->purpose] ?? 'Sin especificar' }}</dd></div>
                                <div><dt>Ubicación</dt><dd>{{ $animal->farm?->name ?? 'Sin finca' }}<small>{{ $animal->paddock?->name ?? ($animal->location ?: 'Sin potrero') }}</small></dd></div>
                                <div><dt>Madre</dt><dd>{{ $animal->dam ? ($animal->dam->name ?: $animal->dam->ear_tag) : 'No registrada' }}</dd></div>
                                <div><dt>Padre</dt><dd>{{ $animal->sire ? ($animal->sire->name ?: $animal->sire->ear_tag) : 'No registrado' }}</dd></div>
                            </dl>

                            @if ($developmentPhotos->isNotEmpty())
                                <div class="magazine-gallery">
                                    <h3>Su desarrollo</h3>
                                    <ol>
                                        @foreach ($developmentPhotos as $developmentPhoto)
                                            @php
                                                $takenOn = \Illuminate\Support\Carbon::parse($developmentPhoto->getCustomProperty('taken_on', $developmentPhoto->created_at));
                                            @endphp
                                            <li>
                                                <a href="{{ $developmentPhoto->getAvailableUrl(['optimized']) }}" data-lightbox="catalog-{{ $animal->id }}" data-caption="{{ $animal->name ?: $animal->ear_tag }} · {{ $takenOn->translatedFormat('d M Y') }}">
                                                    <img src="{{ $developmentPhoto->getAvailableUrl(['thumb', 'optimized']) }}" alt="Desarrollo de {{ $animal->ear_tag }}" loading="lazy" decoding="async">
                                                </a>
                                                <span>{{ $takenOn->translatedFormat('M Y') }}</span>
                                            </li>
                                        @endforeach
                                    </ol>
                                </div>
                            @endif

                            <a class="magazine-link" href="{{ route('animals.show', $animal) }}">Ver ficha completa <span aria-hidden="true">→</span></a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        <div class="pagination">
            <span>Animales {{ $animals->firstItem() }}–{{ $animals->lastItem() }} de {{ $animals->total() }}</span>
            {{ $animals->onEachSide(1)->links() }}
        </div>
    @endif
@endsection
