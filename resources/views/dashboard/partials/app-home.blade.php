{{-- Inicio con aspecto de app: banners que se deslizan con lo más importante del día y accesos rápidos con iconos. --}}
@php
    $user = auth()->user();
    $appCoverTenant = $user->tenant;
    $appCoverPhoto = $appCoverTenant?->coverPhotoUrl();
    $banners = [];

    $banners[] = [
        'kind' => 'cover',
        'image' => $appCoverPhoto ?? asset('images/Domino.jpeg'),
        'kicker' => $selectedFarm ? 'Tu finca' : 'Tu hato',
        'title' => $selectedFarm?->name ?? ($appCoverTenant?->name ?? 'Todas tus fincas'),
        'text' => number_format($stats['active_animals'], 0, ',', '.').' animales activos · '.number_format($stats['pregnant'], 0, ',', '.').' preñadas',
    ];

    if ($stats['calvings_due'] > 0 && $user->can('reproduction.view')) {
        $banners[] = ['tone' => 'amber', 'art' => '🐄', 'kicker' => 'Partos', 'title' => $stats['calvings_due'] === 1 ? '1 parto por atender' : $stats['calvings_due'].' partos por atender', 'text' => 'Revisa las vacas que ya cumplieron o están por cumplir su fecha.', 'cta' => 'Ver partos', 'url' => route('reproduction.index')];
    }

    if ($insightCount > 0) {
        $banners[] = ['tone' => 'rose', 'art' => '💡', 'kicker' => 'Alertas del hato', 'title' => $insightCount === 1 ? '1 cosa por revisar' : $insightCount.' cosas por revisar', 'text' => 'Vacas vacías, lotes que no ganan peso o caídas de leche, detectadas en tus datos.', 'cta' => 'Ver alertas', 'url' => route('insights.index')];
    }

    if ((float) $stats['milk_today'] <= 0 && $user->can('milk-production.create')) {
        $banners[] = ['tone' => 'blue', 'art' => '🥛', 'kicker' => 'Leche de hoy', 'title' => 'Aún no registras el ordeño', 'text' => 'Anota los litros de la mañana y la tarde en menos de un minuto.', 'cta' => 'Registrar ordeño', 'url' => route('milk-production.create')];
    }

    if ($user->can('weights.view')) {
        $banners[] = ['tone' => 'green', 'art' => '📸', 'kicker' => 'Sin báscula', 'title' => 'Pesa tu ganado con una foto', 'text' => 'Toma o sube una foto de perfil y calcula el peso aproximado.', 'cta' => 'Probar ahora', 'url' => route('weights.estimate')];
    }

    if ($user->can('animals.view') && $user->hasModule('voice')) {
        $banners[] = ['tone' => 'violet', 'art' => '🎙️', 'kicker' => 'Registro por voz', 'title' => 'Dilo y la app lo anota', 'text' => '"Lucera parió una hembra de 32 kilos": así de fácil.', 'cta' => 'Hablar', 'url' => route('voice.index')];
    }

    $banners[] = ['tone' => 'forest', 'art' => '📲', 'kicker' => 'App en tu celular', 'title' => 'Instálala y úsala sin señal', 'text' => 'Queda como una app más y guarda tus registros cuando no hay internet.', 'cta' => 'Cómo instalarla', 'url' => route('install.guide')];

    $shortcuts = array_values(array_filter([
        ['label' => 'Animal', 'route' => 'animals.create', 'can' => 'animals.create', 'tone' => 'green', 'icon' => '<path d="M12 5v14M5 12h14"/>'],
        ['label' => 'Pesaje', 'route' => 'weights.create', 'can' => 'weights.create', 'tone' => 'amber', 'icon' => '<path d="M12 3v18M5 7h14M7 7l-4 8a4 4 0 0 0 8 0zM17 7l-4 8a4 4 0 0 0 8 0z"/>'],
        ['label' => 'Ordeño', 'route' => 'milk-production.create', 'can' => 'milk-production.create', 'tone' => 'blue', 'icon' => '<path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/>'],
        ['label' => 'Reproducción', 'route' => 'reproduction.create', 'can' => 'reproduction.create', 'tone' => 'rose', 'icon' => '<path d="M19 14c1.5-1.5 3-3.2 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.8 0-3 .5-4.5 2-1.5-1.5-2.7-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4 3 5.5l7 7Z"/>'],
        ['label' => 'Por voz', 'route' => 'voice.index', 'can' => 'animals.view', 'tone' => 'violet', 'icon' => '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>'],
        ['label' => 'Jornada', 'route' => 'workday.index', 'can' => 'animals.view', 'tone' => 'teal', 'icon' => '<path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/>'],
        ['label' => 'Gastos', 'route' => 'finance.transactions.create', 'can' => 'finance.transactions.create', 'tone' => 'green', 'icon' => '<path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>'],
        ['label' => 'Clima', 'route' => 'weather.index', 'can' => 'farms.view', 'tone' => 'sky', 'icon' => '<path d="M17.5 19H7a5 5 0 1 1 1.5-9.8A6 6 0 0 1 20 11a4 4 0 0 1-2.5 8z"/>'],
    ], fn (array $shortcut): bool => $user->can($shortcut['can'])));
@endphp

<section class="app-home" aria-label="Lo más importante de hoy">
    <div class="app-banners" data-banner-carousel>
        <div class="app-banner-track" data-banner-track>
            @foreach ($banners as $index => $banner)
                @if (($banner['kind'] ?? null) === 'cover')
                    <article class="app-banner app-banner-cover" data-banner-slide aria-roledescription="banner" aria-label="{{ $index + 1 }} de {{ count($banners) }}">
                        <img src="{{ $banner['image'] }}" alt="" loading="eager">
                        <div class="app-banner-copy">
                            <span class="app-banner-kicker">{{ $banner['kicker'] }}</span>
                            <strong>{{ $banner['title'] }}</strong>
                            <p>{{ $banner['text'] }}</p>
                        </div>
                        @if ($appCoverTenant && $user->can('farms.update'))
                            <label class="app-banner-edit" for="cover-photo-input">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
                                {{ $appCoverPhoto ? 'Cambiar foto' : 'Poner mi foto' }}
                            </label>
                        @endif
                    </article>
                @else
                    <a class="app-banner app-tone-{{ $banner['tone'] }}" href="{{ $banner['url'] }}" data-banner-slide aria-roledescription="banner" aria-label="{{ $banner['title'] }} ({{ $index + 1 }} de {{ count($banners) }})">
                        <div class="app-banner-copy">
                            <span class="app-banner-kicker">{{ $banner['kicker'] }}</span>
                            <strong>{{ $banner['title'] }}</strong>
                            <p>{{ $banner['text'] }}</p>
                            <span class="app-banner-cta">{{ $banner['cta'] }} <span aria-hidden="true">→</span></span>
                        </div>
                        <span class="app-banner-art" aria-hidden="true">{{ $banner['art'] }}</span>
                    </a>
                @endif
            @endforeach
        </div>
        <div class="app-banner-dots" role="tablist" aria-label="Cambiar de banner">
            @foreach ($banners as $index => $banner)
                <button type="button" role="tab" @class(['is-active' => $index === 0]) aria-label="Ver banner {{ $index + 1 }}" data-banner-dot="{{ $index }}"></button>
            @endforeach
        </div>
    </div>

    @if ($shortcuts !== [])
        <nav class="app-shortcuts" aria-label="Accesos rápidos">
            @foreach ($shortcuts as $shortcut)
                <a class="app-shortcut app-tone-{{ $shortcut['tone'] }}" href="{{ route($shortcut['route']) }}" @navLock($shortcut['route'])>
                    <span class="app-shortcut-icon"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $shortcut['icon'] !!}</svg></span>
                    <span>{{ $shortcut['label'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif
</section>
