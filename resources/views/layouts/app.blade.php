<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#183d32">
    <meta name="application-name" content="{{ config('app.name') }}">
    <meta name="offline-sync-url" content="{{ route('offline.sync') }}">
    <meta name="offline-status-url" content="{{ route('offline.status') }}">
    <meta name="offline-user-id" content="{{ auth()->id() }}">
    <meta name="offline-snapshot-url" content="{{ route('offline.snapshot') }}">
    <meta name="offline-operations-url" content="{{ url('offline/operations') }}">
    @can('animals.view')<meta name="offline-app-url" content="{{ route('offline.app') }}">@endcan
    <meta name="install-guide-url" content="{{ route('install.guide') }}">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48" type="image/x-icon">
    <link rel="icon" href="{{ asset('images/rincon-ganadero.png') }}" type="image/png">
    <link rel="apple-touch-icon" href="{{ asset('images/pwa/apple-touch-icon.png') }}">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script>
        (() => {
            const stored = localStorage.getItem('rincon-ganadero-theme');
            const preference = ['light', 'dark', 'system'].includes(stored) ? stored : 'light';
            const dark = preference === 'dark' || (preference === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            document.documentElement.dataset.themePreference = preference;
            try {
                if (sessionStorage.getItem('rincon-ganadero-booted')) document.documentElement.dataset.appBooted = '';
                sessionStorage.setItem('rincon-ganadero-booted', '1');
            } catch (error) {}
        })();
    </script>
    <title>@yield('title', 'Inventario ganadero') | {{ config('app.name') }}</title>
    <style>
        [data-app-loading] { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; background: #17392f; color: #f5f8f1; }
        [data-app-loading] .app-loading-card { display: grid; justify-items: center; gap: 10px; text-align: center; font-family: system-ui, sans-serif; }
        [data-app-loading] .app-loading-spinner { width: 28px; height: 28px; border: 3px solid rgb(255 255 255 / 28%); border-top-color: #f2b178; border-radius: 50%; animation: app-loading-spin .8s linear infinite; }
        @keyframes app-loading-spin { to { transform: rotate(360deg); } }
        [data-app-loading] .gyr-loader { width: 74px; height: 74px; }
        [data-app-loading] .gyr-loader-base { fill: rgb(255 255 255 / 18%); }
        html[data-app-booted] [data-app-loading]:not(.is-navigating) { background: rgb(15 42 33 / 72%); opacity: 0; animation: app-loading-late .2s ease .35s forwards; }
        html[data-app-booted] [data-app-loading].is-ready { animation: none; opacity: 0; visibility: hidden; }
        html[data-app-booted] [data-app-loading] .app-loading-welcome, html:not([data-app-booted]) [data-app-loading] .app-loading-short { display: none; }
        @keyframes app-loading-late { to { opacity: 1; } }
    </style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    @stack('head')
</head>
@php
    $routeSegments = explode('.', (string) request()->route()?->getName());
    $currentModule = $routeSegments[0] === 'admin' ? 'admin' : ($routeSegments[0] === 'animals' && ($routeSegments[1] ?? '') === 'production' ? 'milk-production' : $routeSegments[0]);
    $coverPhoto = auth()->user()?->tenant?->coverPhotoUrl() ?? asset('images/Domino.jpeg');
    $modulePhotos = [
        'animals' => asset('images/girolando-5-8.jpg'),
        'milk-production' => asset('images/girolando-half-blood.jpg'),
        'reproduction' => asset('images/girolando-half-blood.jpg'),
        'weights' => asset('images/girolando-5-8.jpg'),
        'farms' => $coverPhoto,
        'paddocks' => $coverPhoto,
        'animal-movements' => asset('images/girolando-5-8.jpg'),
        'calendar' => $coverPhoto,
        'weather' => $coverPhoto,
        'workday' => asset('images/girolando-5-8.jpg'),
        'insights' => asset('images/girolando-half-blood.jpg'),
        'weekly-summary' => $coverPhoto,
    ];
@endphp
<body class="@yield('body_class')" data-module="{{ $currentModule }}" @isset($modulePhotos[$currentModule]) data-module-photo style="--module-photo: url('{{ $modulePhotos[$currentModule] }}')" @endisset>
    <div class="app-loading" data-app-loading role="status" aria-live="polite">
        <div class="app-loading-card">
            <span class="gyr-loader-stage"><x-gyr-loader id="gyr-app" /></span>
            <strong data-app-loading-title><span class="app-loading-welcome">Bienvenido a Rincón Ganadero</span><span class="app-loading-short">Cargando…</span></strong>
            <span data-app-loading-text><span class="app-loading-welcome">Preparando tu espacio de trabajo…</span><span class="app-loading-short">Un momento, por favor…</span></span>
        </div>
    </div>
    <div class="app-shell">
        <aside class="sidebar" id="app-sidebar" data-mobile-menu>
            <span class="sheet-handle" data-sheet-handle aria-hidden="true"></span>
            <button type="button" class="sidebar-close" data-mobile-menu-close aria-label="Cerrar menú">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg>
            </button>
            <a class="brand" href="{{ route('dashboard') }}">
                <img class="brand-mark" src="{{ asset('images/rincon-ganadero.png') }}" alt="Logo de Rincón Ganadero con ganado Gyr y las iniciales AR">
                <span>
                    <span class="brand-name">Rincón Ganadero</span>
                    <span class="brand-caption">Cuaderno de campo</span>
                </span>
            </a>
            <div class="mobile-account" aria-label="Tu cuenta">
                <a class="mobile-account-profile" href="{{ route('profile.edit') }}">
                    @if (auth()->user()->hasMedia('profile-photo'))
                        <img class="topbar-avatar" src="{{ auth()->user()->getFirstMedia('profile-photo')?->getAvailableUrl(['optimized']) }}" alt="">
                    @else
                        <span class="topbar-avatar topbar-avatar-fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    @endif
                    <span class="mobile-account-identity">
                        <strong>{{ auth()->user()->name }}</strong>
                        <small>{{ \Illuminate\Support\Str::headline(auth()->user()->getRoleNames()->first() ?? 'Usuario') }}</small>
                        <span class="mobile-account-link">Ver mi perfil <span aria-hidden="true">→</span></span>
                    </span>
                </a>
                <div class="mobile-account-controls">
                    <span class="mobile-account-caption">Apariencia</span>
                    <span class="theme-choices mobile-theme-switch" role="group" aria-label="{{ __('ui.theme') }}">
                        <button type="button" data-theme-choice="light" aria-label="{{ __('ui.light') }}"><span aria-hidden="true">☀️</span> Claro</button>
                        <button type="button" data-theme-choice="dark" aria-label="{{ __('ui.dark') }}"><span aria-hidden="true">🌙</span> Oscuro</button>
                    </span>
                    <form method="POST" action="{{ route('logout') }}" data-logout-form>
                        @csrf
                        <button class="mobile-account-logout" type="submit">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/></svg>
                            Cerrar sesión
                        </button>
                    </form>
                </div>
            </div>
            <nav class="main-nav" aria-label="Navegación principal">
                <label class="nav-search">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <span class="visually-hidden">Buscar módulo</span>
                    <input type="search" placeholder="Buscar módulo…" autocomplete="off" enterkeyhint="search" data-nav-search>
                </label>
                <p class="nav-search-empty" data-nav-search-empty hidden>No hay módulos con ese nombre.</p>
                @php
                    $moduleNavigation = app(\App\Services\ModuleNavigation::class);
                    $navSections = $moduleNavigation->sectionsFor(auth()->user());
                    $navBadges = ['notifications' => $unreadNotificationsCount, 'platform' => $pendingPlatformPayments];
                    $navBadgeFor = fn (array $item): int => isset($item['badge']) ? (int) ($navBadges[$item['badge']] ?? 0) : 0;
                @endphp
                <div class="nav-group nav-group-frequent" data-nav-frequent hidden>
                    <div class="nav-label">Lo que más usas</div>
                </div>
                <button type="button" class="nav-more-toggle" data-nav-more-toggle aria-expanded="true" hidden>
                    <span>Más módulos</span>
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div class="nav-all-groups" data-nav-all-groups>
                @foreach ($navSections as $navSection)
                    <div class="nav-group {{ $navSection['admin'] ? 'nav-group-admin' : '' }}">
                    <div class="nav-label">{{ $navSection['label'] }}</div>
                    @foreach ($navSection['hubs'] as $navHub)
                        @php
                            $isActiveHub = $moduleNavigation->isHubActive($navHub);
                            $hubBadge = array_sum(array_map($navBadgeFor, $navHub['items']));
                        @endphp
                        <a class="nav-link {{ $isActiveHub ? 'active' : '' }} {{ count($navHub['items']) > 1 || ! str_starts_with($navHub['items'][0]['label'], $navHub['label']) ? 'has-submodules' : '' }}" href="{{ route($navHub['items'][0]['route']) }}" data-nav-hub="{{ $navHub['key'] }}" @if ($isActiveHub) data-nav-current aria-current="page" @endif>
                            <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">{!! $navHub['icon'] !!}</svg>
                            <span class="nav-link-text">
                                {{ $navHub['label'] }}
                                @if (count($navHub['items']) > 1 || ! str_starts_with($navHub['items'][0]['label'], $navHub['label']))
                                    <small class="nav-submodules">{{ collect($navHub['items'])->pluck('label')->implode(' · ') }}</small>
                                @endif
                            </span>
                            @if ($hubBadge > 0)<span class="nav-badge" aria-label="{{ $hubBadge }} pendientes">{{ $hubBadge > 99 ? '99+' : $hubBadge }}</span>@endif
                        </a>
                    @endforeach
                    </div>
                @endforeach
                </div>
                <script>
                    (() => {
                        const storageKey = 'rincon-ganadero-nav-usage';
                        const frequent = document.querySelector('[data-nav-frequent]');
                        const allGroups = document.querySelector('[data-nav-all-groups]');
                        const toggle = document.querySelector('[data-nav-more-toggle]');
                        const links = [...allGroups.querySelectorAll('[data-nav-hub]')];
                        let usage = {};
                        try { usage = JSON.parse(localStorage.getItem(storageKey) || '{}') || {}; } catch (error) {}

                        const current = allGroups.querySelector('[data-nav-current]');
                        if (current) {
                            usage[current.dataset.navHub] = (usage[current.dataset.navHub] || 0) + 1;
                            try { localStorage.setItem(storageKey, JSON.stringify(usage)); } catch (error) {}
                        }

                        const favorites = links
                            .filter((link) => link.dataset.navHub !== 'dashboard' && (usage[link.dataset.navHub] || 0) >= 3)
                            .sort((a, b) => usage[b.dataset.navHub] - usage[a.dataset.navHub])
                            .slice(0, 5);
                        if (favorites.length < 2 || links.length <= 6) return;

                        const home = links.find((link) => link.dataset.navHub === 'dashboard');
                        (home ? [home, ...favorites] : favorites).forEach((link) => frequent.append(link));
                        allGroups.querySelectorAll('.nav-group').forEach((group) => { group.hidden = !group.querySelector('.nav-link'); });
                        frequent.hidden = false;
                        toggle.hidden = false;
                        const setOpen = (open) => {
                            allGroups.hidden = !open;
                            toggle.setAttribute('aria-expanded', String(open));
                        };
                        const currentIsFavorite = current && (favorites.includes(current) || current === home);
                        setOpen(Boolean(current && !currentIsFavorite) || sessionStorage.getItem('rincon-ganadero-nav-more') === '1');
                        toggle.addEventListener('click', () => {
                            const open = allGroups.hidden;
                            setOpen(open);
                            try { sessionStorage.setItem('rincon-ganadero-nav-more', open ? '1' : '0'); } catch (error) {}
                        });
                    })();
                </script>
                @php
                    $plusModules = $moduleNavigation->plusModulesFor(auth()->user());
                    $isViewingPlus = request()->routeIs('billing.locked');
                @endphp
                @if ($plusModules !== [])
                    <div class="nav-plus" data-nav-plus>
                        <button type="button" class="nav-plus-toggle" data-nav-plus-toggle aria-expanded="{{ $isViewingPlus ? 'true' : 'false' }}" aria-controls="nav-plus-list">
                            <span class="nav-plus-badge">PLUS</span>
                            <span class="nav-plus-title">Módulos de pago <small>{{ count($plusModules) }} {{ count($plusModules) === 1 ? 'módulo' : 'módulos' }} · Ver demos</small></span>
                            <svg class="nav-plus-chevron" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                        </button>
                        <div class="nav-group nav-group-plus" id="nav-plus-list" data-nav-plus-list @unless ($isViewingPlus) hidden @endunless>
                            @foreach ($plusModules as $plusModule)
                                <a class="nav-link nav-link-plus {{ $isViewingPlus && request()->route('module') === $plusModule['module'] ? 'active' : '' }}" href="{{ route('billing.locked', ['module' => $plusModule['module']]) }}" @if ($isViewingPlus && request()->route('module') === $plusModule['module']) aria-current="page" @endif>
                                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 3 2.6 5.6 6.1.7-4.5 4.2 1.2 6L12 16.6 6.6 19.5l1.2-6L3.3 9.3l6.1-.7z"/></svg>
                                    <span class="nav-link-text">{{ $plusModule['label'] }}</span>
                                    <span class="nav-plus-demo" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M8 5v14l11-7z"/></svg>Demo</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                    <script>
                        document.querySelector('[data-nav-plus-toggle]').addEventListener('click', (event) => {
                            const list = document.querySelector('[data-nav-plus-list]');
                            list.hidden = !list.hidden;
                            event.currentTarget.setAttribute('aria-expanded', String(!list.hidden));
                        });
                    </script>
                @endif
                <div class="nav-group nav-group-system">
                <div class="nav-label">Aplicación</div>
                <button class="nav-link" type="button" data-pwa-install>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v12m-5-5 5 5 5-5"/><path d="M4 17v4h16v-4"/></svg> Instalar aplicación
                </button>
                </div>
            </nav>
            <div class="sidebar-foot">Registro de finca<br>Control claro, cada dia.</div>
        </aside>
        <div class="mobile-menu-backdrop" data-mobile-menu-close hidden></div>

        @php
            $isPrimaryMobileRoute = request()->routeIs('dashboard', 'animals.*', 'milk-production.*', 'calendar.*');
        @endphp
        <nav class="mobile-tabbar" aria-label="Navegación rápida">
            @can('animals.view')
            <a class="mobile-tab {{ request()->routeIs('animals.*') && ! request()->routeIs('animals.production.*') ? 'active' : '' }}" href="{{ route('animals.index') }}" @if (request()->routeIs('animals.*') && ! request()->routeIs('animals.production.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/></svg>
                <span>Animales</span>
            </a>
            @endcan
            @if (auth()->user()->can('milk-production.view') && auth()->user()->hasModule('milk-production'))
            <a class="mobile-tab {{ request()->routeIs('milk-production.*', 'animals.production.*') ? 'active' : '' }}" href="{{ route('milk-production.index') }}" @if (request()->routeIs('milk-production.*', 'animals.production.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/><path d="M9 16a3 3 0 0 0 3 3"/></svg>
                <span>Leche</span>
            </a>
            @endif
            @can('dashboard.view')
            <a class="mobile-tab mobile-tab-main {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                <span class="mobile-tab-orb" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                </span>
                <span>Inicio</span>
            </a>
            @endcan
            @if (auth()->user()->can('animals.view') && auth()->user()->hasModule('calendar'))
            <a class="mobile-tab {{ request()->routeIs('calendar.*') ? 'active' : '' }}" href="{{ route('calendar.index') }}" @if (request()->routeIs('calendar.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01"/></svg>
                <span>Calendario</span>
            </a>
            @endif
            <button type="button" class="mobile-tab {{ $isPrimaryMobileRoute ? '' : 'active' }}" data-mobile-menu-toggle aria-controls="app-sidebar" aria-expanded="false">
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                <span>Más</span>
                @if ($unreadNotificationsCount > 0)<b class="mobile-tab-badge" aria-label="{{ $unreadNotificationsCount }} notificaciones sin leer">{{ $unreadNotificationsCount > 9 ? '9+' : $unreadNotificationsCount }}</b>@endif
            </button>
        </nav>

        <div class="workspace">
            <header class="topbar">
                <div class="topbar-heading">
                    @unless (request()->routeIs('dashboard'))
                        <a class="topbar-back" href="{{ route('dashboard') }}" data-topbar-back aria-label="Volver">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg>
                        </a>
                    @else
                        <img class="topbar-logo" src="{{ asset('images/rincon-ganadero.png') }}" alt="">
                    @endunless
                    <span class="topbar-titles">
                        <strong class="topbar-page">@yield('title', 'Inventario ganadero')</strong>
                        <small class="topbar-context">{{ auth()->user()->tenant?->name ?? config('app.name') }}</small>
                    </span>
                </div>
                <div class="topbar-account">
                    <div class="connection-indicator-wrap">
                        <button type="button" class="connection-indicator" data-offline-indicator data-state="checking" aria-haspopup="true" aria-expanded="false" aria-controls="offline-panel">
                            <span class="connection-dot" aria-hidden="true"></span>
                            <span class="connection-label" data-offline-indicator-label>Comprobando…</span>
                            <span class="connection-count" data-offline-indicator-count hidden>0</span>
                        </button>
                        <div class="offline-panel" id="offline-panel" data-offline-panel role="dialog" aria-label="Registros guardados sin conexión" hidden>
                            <div class="offline-panel-head">
                                <strong>Modo sin conexión</strong>
                                <p data-offline-panel-state>Verificando la conexión con el servidor.</p>
                            </div>
                            <dl class="offline-stats" data-offline-stats></dl>
                            <div class="offline-farms" data-offline-farms></div>
                            <ul class="offline-queue" data-offline-list></ul>
                            <div class="offline-panel-foot">
                                <button type="button" class="button button-primary button-small" data-offline-sync-now disabled>Sincronizar ahora</button>
                            </div>
                        </div>
                    </div>
                    @can('animals.view')
                    <a class="topbar-bell {{ $unreadNotificationsCount > 0 ? 'has-unread' : '' }}" href="{{ route('notifications.index') }}" aria-label="{{ $unreadNotificationsCount > 0 ? 'Notificaciones: '.$unreadNotificationsCount.' sin leer' : 'Notificaciones' }}" title="Notificaciones">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                        @if ($unreadNotificationsCount > 0)<span class="topbar-bell-count" data-unread-count>{{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}</span>@endif
                    </a>
                    @endcan
                    <label class="theme-control" for="theme-preference">
                        <span class="visually-hidden">{{ __('ui.theme') }}</span>
                        <span class="theme-choices" role="group" aria-label="{{ __('ui.theme') }}">
                            <button type="button" data-theme-choice="light" aria-label="{{ __('ui.light') }}">☀</button>
                            <button type="button" data-theme-choice="dark" aria-label="{{ __('ui.dark') }}">☾</button>
                        </span>
                    </label>
                    <a class="topbar-profile" href="{{ route('profile.edit') }}" aria-label="Editar perfil de {{ auth()->user()->name }}">
                        @if (auth()->user()->hasMedia('profile-photo'))
                            <img class="topbar-avatar" src="{{ auth()->user()->getFirstMedia('profile-photo')?->getAvailableUrl(['optimized']) }}" alt="">
                        @else
                            <span class="topbar-avatar topbar-avatar-fallback" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                        @endif
                        <span class="topbar-status"><span class="status-dot"></span> {{ auth()->user()->name }}</span>
                    </a>
                    <form method="POST" action="{{ route('logout') }}" data-logout-form>
                        @csrf
                        <button class="topbar-logout" type="submit" title="Cerrar sesión">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/></svg>
                            <span>Cerrar sesión</span>
                        </button>
                    </form>
                </div>
            </header>
            <main class="main-content">
                <div class="offline-status" data-offline-status role="status" aria-live="polite" hidden></div>
                @if (session('success'))
                    <div class="flash" data-flash data-swal-toast="{{ session('success') }}" role="status">
                        <span>{{ session('success') }}</span>
                        <button class="flash-close" type="button" data-dismiss aria-label="Cerrar">&times;</button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="flash flash-error" data-flash data-swal-error="{{ session('error') }}" role="alert">
                        <span>{{ session('error') }}</span>
                        <button class="flash-close" type="button" data-dismiss aria-label="Cerrar">&times;</button>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="notice notice-error" role="alert">
                        @foreach ($errors->all() as $error)
                            <div data-validation-error>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif
                @if ($subscriptionTenant && ! request()->routeIs('billing.*'))
                    @php
                        $subscriptionState = $subscriptionTenant->subscriptionState();
                        $daysLeft = $subscriptionTenant->daysUntilRenewal();
                    @endphp
                    @if (in_array($subscriptionState, ['trial', 'grace', 'read_only', 'expired'], true) || ($subscriptionState === 'active' && $daysLeft !== null && $daysLeft <= 5))
                        <div class="plan-banner plan-banner-{{ $subscriptionState }}" role="status">
                            <span>
                                @switch($subscriptionState)
                                    @case('trial') Estás probando el plan <strong>{{ $subscriptionTenant->plan?->name }}</strong>: te quedan {{ max(0, $daysLeft) }} días. @break
                                    @case('grace') Tu plan <strong>{{ $subscriptionTenant->plan?->name }}</strong> venció. Renueva pronto para no perder los módulos pagos. @break
                                    @case('read_only') Tu plan <strong>{{ $subscriptionTenant->plan?->name }}</strong> venció y tu cuenta está en <strong>solo lectura</strong>: puedes consultar todo, pero no registrar ni cambiar información. Renueva para seguir trabajando. @break
                                    @case('expired') Tu plan pago venció y pasaste al plan gratuito. Tus datos están seguros: renueva para recuperar todos los módulos. @break
                                    @default Tu plan <strong>{{ $subscriptionTenant->plan?->name }}</strong> vence en {{ max(0, $daysLeft) }} días.
                                @endswitch
                            </span>
                            @can('billing.manage')<a class="button button-primary" href="{{ route('billing.index') }}">Ver mi plan</a>@endcan
                        </div>
                    @endif
                @endif
                @php($currentNavHub = $moduleNavigation->currentHubFor(auth()->user()))
                @if ($currentNavHub)
                    <nav class="module-tabs" aria-label="Módulos de {{ $currentNavHub['label'] }}" data-module-tabs>
                        @foreach ($currentNavHub['items'] as $navItem)
                            @php($isActiveTab = $moduleNavigation->isItemActive($navItem))
                            <a class="module-tab {{ $isActiveTab ? 'is-active' : '' }}" href="{{ route($navItem['route']) }}" @if ($isActiveTab) aria-current="page" @endif>
                                {{ $navItem['label'] }}
                                @if ($navBadgeFor($navItem) > 0)<span class="nav-badge">{{ $navBadgeFor($navItem) > 99 ? '99+' : $navBadgeFor($navItem) }}</span>@endif
                            </a>
                        @endforeach
                    </nav>
                @endif
                @yield('content')
            </main>
        </div>
    </div>
    <x-assistant />
</body>
</html>
