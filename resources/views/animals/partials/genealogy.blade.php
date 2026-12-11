{{-- Árbol genealógico: el animal abajo, padre y madre juntos encima y los abuelos arriba (OrgChart). --}}
<section class="genealogy-panel" aria-labelledby="genealogy-title">
    <header class="genealogy-head">
        <div>
            <h2 id="genealogy-title">Árbol genealógico</h2>
            <p>Padre y madre juntos, y encima los abuelos. Toca una tarjeta para abrir su ficha.</p>
        </div>
        <ul class="genealogy-legend" aria-label="Convenciones">
            <li style="--gn-dot: var(--gn-male)"><i></i> Macho</li>
            <li style="--gn-dot: var(--gn-female)"><i></i> Hembra</li>
            <li class="is-missing"><i></i> Sin registrar</li>
        </ul>
    </header>

    <div class="genealogy-chart" data-genealogy-chart data-genealogy='@json($pedigree)' role="img" aria-label="Árbol genealógico de {{ $animal->ear_tag }}: padre {{ $animal->sire?->ear_tag ?? 'sin registrar' }}, madre {{ $animal->dam?->ear_tag ?? 'sin registrar' }}">
        <noscript>
            <p>Padre: {{ $animal->sire?->ear_tag ?? 'Sin registrar' }} · Madre: {{ $animal->dam?->ear_tag ?? 'Sin registrar' }}</p>
        </noscript>
    </div>
    <p class="genealogy-hint">Desliza a los lados para ver todo el árbol.</p>

    <div class="genealogy-offspring">
        <h3>Crías <span>{{ $offspring->count() === \App\Services\AnimalGenealogy::OFFSPRING_LIMIT ? 'últimas '.$offspring->count() : $offspring->count() }}</span></h3>
        @if ($offspring->isEmpty())
            <p class="event-description">{{ $animal->sex === 'male' ? 'Todavía no hay crías registradas con este animal como padre.' : 'Todavía no hay crías registradas de este animal.' }}</p>
        @else
            <ul class="genealogy-calves">
                @foreach ($offspring as $calf)
                    <li>
                        <a class="genealogy-calf is-{{ $calf['sex'] ?: 'unknown' }}" href="{{ $calf['url'] }}">
                            <span class="genealogy-photo">
                                @if ($calf['photo'])
                                    <img src="{{ $calf['photo'] }}" alt="" loading="lazy">
                                @else
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/></svg>
                                @endif
                            </span>
                            <span class="genealogy-calf-text">
                                <strong>{{ $calf['title'] }}</strong>
                                <small>{{ $calf['name'] }}{{ $calf['sex'] === 'male' ? ' · Macho' : ($calf['sex'] === 'female' ? ' · Hembra' : '') }}</small>
                            </span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
