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
                <div class="nav-group">
                <div class="nav-label">Operación</div>
                @can('dashboard.view')
                <a class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" @navLock('dashboard')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg> {{ __('ui.menu.dashboard') }}
                </a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('workday.*') ? 'active' : '' }}" href="{{ route('workday.index') }}" @navLock('workday.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 11l3 3 8-8"/><path d="M20 12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9"/></svg> Modo jornada
                </a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('voice.*') ? 'active' : '' }}" href="{{ route('voice.index') }}" @navLock('voice.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4"/></svg> Registro por voz
                </a>
                @endcan
                @can('dashboard.view')
                <a class="nav-link {{ request()->routeIs('weekly-summary.*') ? 'active' : '' }}" href="{{ route('weekly-summary.show') }}" @navLock('weekly-summary.show')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 13h3M8 17h8"/></svg> Resumen semanal
                </a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('insights.*') ? 'active' : '' }}" href="{{ route('insights.index') }}" @navLock('insights.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2a7 7 0 0 0-4 12.7V17h8v-2.3A7 7 0 0 0 12 2z"/><path d="M9 21h6M12 6v4M12 13h.01"/></svg> Alertas del hato
                </a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('animals.*') ? 'active' : '' }}" href="{{ route('animals.index') }}" @navLock('animals.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/></svg> {{ __('ui.menu.animals') }}
                </a>
                @endcan
                </div>
                <div class="nav-group">
                <div class="nav-label">Fincas y movimientos</div>
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}" href="{{ route('notifications.index') }}" @navLock('notifications.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg> {{ __('ui.menu.notifications') }}@if ($unreadNotificationsCount > 0)<span class="nav-badge" aria-label="{{ $unreadNotificationsCount }} sin leer">{{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}</span>@endif</a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}" href="{{ route('calendar.index') }}" @navLock('calendar.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01M8 18h.01M12 18h.01"/></svg> {{ __('ui.menu.calendar') }}
                </a>
                @endcan
                @can('farms.view')
                <a class="nav-link {{ request()->routeIs('weather.*') ? 'active' : '' }}" href="{{ route('weather.index') }}" @navLock('weather.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 17a4 4 0 0 1-.6-7.96A6 6 0 0 1 18 10a3.5 3.5 0 0 1 0 7z"/><path d="m9 20-1 2m5-2-1 2m5-2-1 2"/></svg> {{ __('ui.menu.weather') }}
                </a>
                @endcan
                @can('farms.view')
                <a class="nav-link {{ request()->routeIs('farms.*') && ! request()->routeIs('farms.map*') ? 'active' : '' }}" href="{{ route('farms.index') }}" @navLock('farms.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 21V9l9-6 9 6v12"/><path d="M7 21v-8h10v8M10 13v3m4-3v3M2 21h20"/></svg> {{ __('ui.menu.farms') }}
                </a>
                @endcan
                @can('farm-maps.view')
                <a class="nav-link {{ request()->routeIs('farms.map*', 'farm-maps.*') ? 'active' : '' }}" href="{{ route('farm-maps.index') }}" @navLock('farm-maps.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 6 6-3 6 3 6-3v15l-6 3-6-3-6 3z"/><path d="M9 3v15m6-12v15"/></svg> {{ __('ui.menu.farm_maps') }}
                </a>
                @endcan
                @can('paddocks.view')
                <a class="nav-link {{ request()->routeIs('paddocks.*') ? 'active' : '' }}" href="{{ route('paddocks.index') }}" @navLock('paddocks.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18M3 15h18M9 3v18m6-18v18"/></svg> {{ __('ui.menu.paddocks') }}
                </a>
                @endcan
                @can('animal-movements.view')
                <a class="nav-link {{ request()->routeIs('animal-movements.*') ? 'active' : '' }}" href="{{ route('animal-movements.index') }}" @navLock('animal-movements.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 7h14m0 0-4-4m4 4-4 4M17 17H3m0 0 4 4m-4-4 4-4"/></svg> {{ __('ui.menu.movements') }}
                </a>
                @endcan
                </div>
                <div class="nav-group">
                <div class="nav-label">Salud y producción</div>
                @can('reproduction.view')
                <a class="nav-link {{ request()->routeIs('reproduction.*') ? 'active' : '' }}" href="{{ route('reproduction.index') }}" @navLock('reproduction.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8l1.1 1.1L12 21l7.8-7.5 1.1-1.1a5.5 5.5 0 0 0-.1-7.8Z"/></svg> {{ __('ui.menu.reproduction') }}
                </a>
                @endcan
                @can('milk-production.view')
                <a class="nav-link {{ request()->routeIs('milk-production.*', 'animals.production.*') ? 'active' : '' }}" href="{{ route('milk-production.index') }}" @navLock('milk-production.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/><path d="M9 16a3 3 0 0 0 3 3"/></svg> {{ __('ui.menu.milk') }}
                </a>
                @endcan
                @can('weights.view')
                <a class="nav-link {{ request()->routeIs('weights.*') ? 'active' : '' }}" href="{{ route('weights.index') }}" @navLock('weights.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 17 9 11l4 4 8-9"/><path d="M15 6h6v6M4 21h16"/></svg> {{ __('ui.menu.weights') }}
                </a>
                @endcan
                @can('animals.view')
                <a class="nav-link {{ request()->routeIs('offline.app') ? 'active' : '' }}" href="{{ route('offline.app') }}" @navLock('offline.app')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 20h.01"/><path d="M8.5 16.5a5 5 0 0 1 7 0"/><path d="M5 13a10 10 0 0 1 5.2-2.8M19 13a10 10 0 0 0-2-1.5"/><path d="m2 2 20 20"/></svg> {{ __('ui.menu.field_mode') }}
                </a>
                <a class="nav-link {{ request()->routeIs('medications.*') ? 'active' : '' }}" href="{{ route('medications.dose') }}" @navLock('medications.dose')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m18 2 4 4M17 7l3-3M19 9 8.7 19.3a1 1 0 0 1-1.4 0l-2.6-2.6a1 1 0 0 1 0-1.4L15 5M9 11l4 4M5 19l-3 3M14 4l6 6"/></svg> {{ __('ui.menu.medications') }}
                </a>
                @endcan
                @can('finance.view')
                <a class="nav-link {{ request()->routeIs('cattle-prices.*') ? 'active' : '' }}" href="{{ route('cattle-prices.index') }}" @navLock('cattle-prices.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-6"/><path d="M16 7h4v4"/></svg> {{ __('ui.menu.cattle_prices') }}
                </a>
                @endcan
                @can('finance.view')
                <a class="nav-link {{ request()->routeIs('finance.*') ? 'active' : '' }}" href="{{ route('finance.index') }}" @navLock('finance.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><ellipse cx="12" cy="12" rx="9" ry="9"/><path d="M15.5 8.5c-.7-.7-1.8-1-3.1-1-1.7 0-2.9.8-2.9 2s1 1.8 2.8 2.2l.8.2c1.8.4 2.9 1 2.9 2.3s-1.3 2.3-3.3 2.3c-1.4 0-2.7-.5-3.5-1.3M12 5.5v13"/></svg> {{ __('ui.menu.finance') }}
                </a>
                @endcan
                </div>
                <div class="nav-group">
                <div class="nav-label">Finanzas y reportes</div>
                @can('reports.view')
                <a class="nav-link {{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}" @navLock('reports.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5 3h10l4 4v14H5z"/><path d="M15 3v5h5M8 13h8m-8 4h8"/></svg> Reportes
                </a>
                @endcan
                </div>
                <div class="nav-group nav-group-admin">
                <div class="nav-label">Administración</div>
                @can('platform.manage')
                <a class="nav-link {{ request()->routeIs('platform.*') ? 'active' : '' }}" href="{{ route('platform.index') }}">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 8l4.5 4L12 5l4.5 7L21 8l-2 11H5z"/></svg> Plataforma
                    @if ($pendingPlatformPayments > 0)<span class="nav-badge" aria-label="{{ $pendingPlatformPayments }} pagos por validar">{{ $pendingPlatformPayments }}</span>@endif
                </a>
                @endcan
                @if (auth()->user()->tenant_id && auth()->user()->can('billing.manage') && ! auth()->user()->isPlatformOwner())
                <a class="nav-link {{ request()->routeIs('billing.*') ? 'active' : '' }}" href="{{ route('billing.index') }}">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg> Mi plan
                </a>
                @endif
                @can('support.use')
                <a class="nav-link {{ request()->routeIs('support.*') ? 'active' : '' }}" href="{{ route('support.index') }}">
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .8-1 1.5v.2M12 16.5h.01"/></svg> Soporte y PQR
                </a>
                @endcan
                @can('users.view')
                <a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}" @navLock('admin.users.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6m3-3h-6"/></svg> Usuarios
                </a>
                @endcan
                @can('roles.view')
                <a class="nav-link {{ request()->routeIs('admin.roles.*') ? 'active' : '' }}" href="{{ route('admin.roles.index') }}" @navLock('admin.roles.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m12 3 8 4v5c0 5-3.4 8-8 9-4.6-1-8-4-8-9V7z"/><path d="m9 12 2 2 4-4"/></svg> Roles
                </a>
                @endcan
                @can('catalogs.manage')
                <a class="nav-link {{ request()->routeIs('admin.species.*', 'admin.breeds.*') ? 'active' : '' }}" href="{{ route('admin.species.index') }}" @navLock('admin.species.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 5h16M4 12h16M4 19h10"/><circle cx="19" cy="19" r="2"/></svg> Especies y razas
                </a>
                @endcan
                @can('permissions.manage')
                <a class="nav-link {{ request()->routeIs('admin.permissions.*') ? 'active' : '' }}" href="{{ route('admin.permissions.index') }}" @navLock('admin.permissions.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 14a5 5 0 1 1 4.9-6H22v4h-3v3h-3v-3h-4.1A5 5 0 0 1 7 14Z"/><circle cx="7" cy="9" r="1"/></svg> Permisos
                </a>
                @endcan
                @can('activity-log.view')
                <a class="nav-link {{ request()->routeIs('admin.activity-log.*') ? 'active' : '' }}" href="{{ route('admin.activity-log.index') }}" @navLock('admin.activity-log.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 12h4l3-8 4 16 3-8h4"/><circle cx="12" cy="12" r="10"/></svg> Bitácora
                </a>
                @endcan
                @if (auth()->user()->hasRole(\App\AccessControl::SUPER_ADMIN_ROLE) && auth()->user()->can('backups.manage'))
                <a class="nav-link {{ request()->routeIs('admin.backups.*') ? 'active' : '' }}" href="{{ route('admin.backups.index') }}" @navLock('admin.backups.index')>
                    <svg class="nav-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v12m-5-5 5 5 5-5"/><path d="M4 17v4h16v-4"/></svg> Copias de seguridad
                </a>
                @endif
                </div>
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
            <a class="mobile-tab {{ request()->routeIs('animals.*') && ! request()->routeIs('animals.production.*') ? 'active' : '' }}" href="{{ route('animals.index') }}" @navLock('animals.index') @if (request()->routeIs('animals.*') && ! request()->routeIs('animals.production.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 8 4 5 2 7l2 5v4a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-4l2-5-2-2-3 3z"/><path d="M9 12h.01M15 12h.01M9 16h6"/></svg>
                <span>Animales</span>
            </a>
            @endcan
            @can('milk-production.view')
            <a class="mobile-tab {{ request()->routeIs('milk-production.*', 'animals.production.*') ? 'active' : '' }}" href="{{ route('milk-production.index') }}" @navLock('milk-production.index') @if (request()->routeIs('milk-production.*', 'animals.production.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/><path d="M9 16a3 3 0 0 0 3 3"/></svg>
                <span>Leche</span>
            </a>
            @endcan
            @can('dashboard.view')
            <a class="mobile-tab mobile-tab-main {{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}" @navLock('dashboard') @if (request()->routeIs('dashboard')) aria-current="page" @endif>
                <span class="mobile-tab-orb" aria-hidden="true">
                    <svg viewBox="0 0 24 24" focusable="false"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6H9v6H4a1 1 0 0 1-1-1z"/></svg>
                </span>
                <span>Inicio</span>
            </a>
            @endcan
            @can('animals.view')
            <a class="mobile-tab {{ request()->routeIs('calendar.*') ? 'active' : '' }}" href="{{ route('calendar.index') }}" @navLock('calendar.index') @if (request()->routeIs('calendar.*')) aria-current="page" @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 14h.01M12 14h.01M16 14h.01"/></svg>
                <span>Calendario</span>
            </a>
            @endcan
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
                @yield('content')
            </main>
        </div>
    </div>
    <x-assistant />
</body>
</html>
