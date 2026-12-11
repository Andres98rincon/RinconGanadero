@extends('layouts.app')

@section('title', 'Instalar la app')

@section('content')
    @php
        $appName = config('app.name');
        $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'rinconganadero.com';
        $icon = asset('images/pwa/icon-192.png');
        $guides = [
            'android' => [
                'label' => 'Android',
                'hint' => 'Con Google Chrome',
                'steps' => [
                    ['title' => 'Abre el menú', 'text' => 'En Chrome, toca los tres puntos ⋮ de la esquina superior derecha.'],
                    ['title' => 'Instalar aplicación', 'text' => 'Elige «Instalar aplicación» o «Añadir a pantalla de inicio».'],
                    ['title' => 'Confirma', 'text' => 'Toca «Instalar» en el mensaje que aparece abajo.'],
                    ['title' => 'Busca el ícono', 'text' => 'El ícono de '.$appName.' aparece en tu pantalla principal.'],
                    ['title' => '¡Lista!', 'text' => 'Ábrela como cualquier app: pantalla completa y funciona sin señal.'],
                ],
            ],
            'iphone' => [
                'label' => 'iPhone',
                'hint' => 'Con Safari',
                'steps' => [
                    ['title' => 'Toca Compartir', 'text' => 'En Safari, toca el botón Compartir ⬆︎ de la barra inferior.'],
                    ['title' => 'Añadir a inicio', 'text' => 'Desliza y elige «Añadir a pantalla de inicio».'],
                    ['title' => 'Confirma', 'text' => 'Toca «Añadir» en la esquina superior derecha.'],
                    ['title' => 'Busca el ícono', 'text' => 'El ícono de '.$appName.' queda junto a tus otras apps.'],
                    ['title' => '¡Lista!', 'text' => 'Se abre a pantalla completa, sin barras del navegador.'],
                ],
            ],
            'desktop' => [
                'label' => 'Computador',
                'hint' => 'Con Chrome o Edge',
                'steps' => [
                    ['title' => 'Botón de instalar', 'text' => 'En la barra de direcciones, haz clic en el ícono de instalar ⊕.'],
                    ['title' => 'Confirma', 'text' => 'Haz clic en «Instalar».'],
                    ['title' => '¡Lista!', 'text' => 'Se abre en su propia ventana y queda en el menú de inicio y en la barra de tareas.'],
                ],
            ],
        ];
    @endphp

    <div class="ig" data-install-guide>
        <header class="ig-hero">
            <div>
                <span class="ig-eyebrow">Guía rápida · menos de 1 minuto</span>
                <h1>Lleva {{ $appName }} en tu pantalla principal</h1>
                <p>Instálala como una app: se abre con un toque, a pantalla completa, y sigue funcionando en el potrero aunque no haya señal.</p>
                <div class="ig-hero-actions">
                    <button class="ig-install" type="button" data-pwa-install>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5"/><path d="M4 17v4h16v-4"/></svg>
                        Instalar ahora
                    </button>
                    <span class="ig-hero-note">Si tu navegador no lo permite directo, sigue el video de tu equipo.</span>
                </div>
            </div>
            <ul class="ig-perks">
                <li><span>⚡</span><div><strong>Un toque</strong><small>Sin buscar la página</small></div></li>
                <li><span>📶</span><div><strong>Sin señal</strong><small>Registra en el campo</small></div></li>
                <li><span>🔔</span><div><strong>Avisos</strong><small>Vacunas, partos y pesajes</small></div></li>
            </ul>
        </header>

        <div class="ig-tabs" role="tablist" aria-label="Elige tu equipo">
            @foreach ($guides as $key => $guide)
                <button class="ig-tab" type="button" role="tab" id="ig-tab-{{ $key }}" aria-controls="ig-panel-{{ $key }}" aria-selected="false" data-ig-tab="{{ $key }}">
                    <strong>{{ $guide['label'] }}</strong><small>{{ $guide['hint'] }}</small>
                </button>
            @endforeach
        </div>

        @foreach ($guides as $key => $guide)
            <section class="ig-panel" id="ig-panel-{{ $key }}" role="tabpanel" aria-labelledby="ig-tab-{{ $key }}" data-ig-panel="{{ $key }}" hidden>
                <div class="ig-player" data-ig-player data-steps="{{ count($guide['steps']) }}" data-step="1">
                    <div class="ig-device ig-device-{{ $key === 'desktop' ? 'desktop' : 'phone' }} ig-{{ $key }}" aria-hidden="true">
                        <div class="ig-screen">
                            @if ($key === 'android')
                                <div class="ig-layer" data-on="1,2,3">
                                    <div class="ig-status"><span>9:41</span><span>▂▄▆ ▮</span></div>
                                    <div class="ig-chrome-bar"><span class="ig-url">🔒 {{ $host }}</span><span class="ig-dots ig-target" data-target="1">⋮</span></div>
                                    @include('install.partials.page-mock')
                                </div>
                                <div class="ig-layer ig-menu" data-on="2">
                                    <span>Nueva pestaña</span><span>Historial</span><span>Descargas</span>
                                    <span class="ig-target is-highlight" data-target="2">⊕ Instalar aplicación</span>
                                    <span>Configuración</span>
                                </div>
                                <div class="ig-layer ig-scrim" data-on="3"></div>
                                <div class="ig-layer ig-sheet" data-on="3">
                                    <strong>¿Instalar app?</strong>
                                    <div class="ig-sheet-app"><img src="{{ $icon }}" alt=""><div><b>{{ $appName }}</b><small>{{ $host }}</small></div></div>
                                    <div class="ig-sheet-actions"><span>Cancelar</span><span class="ig-btn ig-target" data-target="3">Instalar</span></div>
                                </div>
                            @elseif ($key === 'iphone')
                                <div class="ig-layer" data-on="1,2">
                                    <div class="ig-status"><span>9:41</span><span>▂▄▆ ▮</span></div>
                                    @include('install.partials.page-mock')
                                    <div class="ig-safari-bar"><span>‹</span><span>›</span><span class="ig-share ig-target" data-target="1">⬆︎</span><span>📖</span><span>⧉</span></div>
                                </div>
                                <div class="ig-layer ig-scrim" data-on="2"></div>
                                <div class="ig-layer ig-share-sheet" data-on="2">
                                    <div class="ig-share-head"><img src="{{ $icon }}" alt=""><div><b>{{ $appName }}</b><small>{{ $host }}</small></div></div>
                                    <span>Copiar</span><span>Añadir a la lista de lectura</span><span>Añadir a favoritos</span>
                                    <span class="ig-target is-highlight" data-target="2">Añadir a pantalla de inicio <i>⊞</i></span>
                                </div>
                                <div class="ig-layer ig-add" data-on="3">
                                    <div class="ig-status"><span>9:41</span><span>▂▄▆ ▮</span></div>
                                    <div class="ig-add-bar"><span>Cancelar</span><b>Añadir a inicio</b><span class="ig-target" data-target="3">Añadir</span></div>
                                    <div class="ig-add-card"><img src="{{ $icon }}" alt=""><div><b>{{ $appName }}</b><small>{{ $host }}</small></div></div>
                                    <p>Se añadirá un ícono a tu pantalla de inicio para acceder rápidamente a este sitio.</p>
                                </div>
                            @else
                                <div class="ig-layer" data-on="1,2">
                                    <div class="ig-window-bar"><i></i><i></i><i></i><span class="ig-url">🔒 {{ $host }}<em class="ig-install-chip ig-target" data-target="1">⊕</em></span></div>
                                    @include('install.partials.page-mock')
                                </div>
                                <div class="ig-layer ig-popup" data-on="2">
                                    <strong>¿Instalar app?</strong>
                                    <div class="ig-sheet-app"><img src="{{ $icon }}" alt=""><div><b>{{ $appName }}</b><small>{{ $host }}</small></div></div>
                                    <div class="ig-sheet-actions"><span class="ig-btn ig-target" data-target="2">Instalar</span><span>Cancelar</span></div>
                                </div>
                                <div class="ig-layer ig-standalone" data-on="3">
                                    <div class="ig-window-bar ig-app-bar"><img src="{{ $icon }}" alt=""><b>{{ $appName }}</b><span>— ▢ ✕</span></div>
                                    @include('install.partials.page-mock')
                                    <div class="ig-taskbar"><i></i><i></i><img src="{{ $icon }}" alt=""><i></i></div>
                                </div>
                            @endif

                            @if ($key !== 'desktop')
                                <div class="ig-layer ig-home" data-on="4,5">
                                    <div class="ig-status ig-status-light"><span>9:41</span><span>▂▄▆ ▮</span></div>
                                    <div class="ig-home-grid">
                                        @for ($i = 0; $i < 11; $i++)<i style="--hue: {{ [150, 30, 210, 0, 270, 190, 45, 330, 110, 240, 15][$i] }}"></i>@endfor
                                        <span class="ig-new-app ig-target" data-target="4"><img src="{{ $icon }}" alt=""><small>Rincón</small></span>
                                    </div>
                                    <div class="ig-dock"><i style="--hue: 140"></i><i style="--hue: 210"></i><i style="--hue: 20"></i><i style="--hue: 280"></i></div>
                                </div>
                                <div class="ig-layer ig-splash" data-on="5">
                                    <img src="{{ $icon }}" alt="">
                                    <b>{{ $appName }}</b>
                                    <span class="ig-splash-bar"><i></i></span>
                                </div>
                            @endif
                            <span class="ig-finger"><span class="ig-ripple"></span></span>
                        </div>
                    </div>

                    <div class="ig-side">
                        <ol class="ig-steps">
                            @foreach ($guide['steps'] as $step)
                                <li>
                                    <button type="button" data-ig-goto="{{ $loop->iteration }}">
                                        <span class="ig-step-num">{{ $loop->iteration }}</span>
                                        <span><strong>{{ $step['title'] }}</strong><small>{{ $step['text'] }}</small></span>
                                        <i class="ig-step-bar"><i></i></i>
                                    </button>
                                </li>
                            @endforeach
                        </ol>
                        <div class="ig-controls">
                            <button type="button" data-ig-toggle aria-label="Pausar">❚❚ Pausar</button>
                            <button type="button" data-ig-restart>↺ Ver de nuevo</button>
                        </div>
                    </div>
                </div>
            </section>
        @endforeach

        <p class="ig-footnote">¿No te aparece la opción? Actualiza tu navegador o ábrela desde Chrome (Android y computador) o Safari (iPhone). Si sigues con dudas, escríbenos desde Soporte.</p>
    </div>

    <script>
        (() => {
            const root = document.querySelector('[data-install-guide]');
            if (!root) return;

            const show = (key) => {
                root.querySelectorAll('[data-ig-tab]').forEach((tab) => tab.setAttribute('aria-selected', String(tab.dataset.igTab === key)));
                root.querySelectorAll('[data-ig-panel]').forEach((panel) => {
                    const active = panel.dataset.igPanel === key;
                    const player = panel.querySelector('[data-ig-player]');
                    panel.hidden = !active;
                    active ? player.igPlayer?.start() : player.igPlayer?.stop();
                });
            };

            const ua = navigator.userAgent;
            const isIos = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
            const initial = isIos ? 'iphone' : /android/i.test(ua) ? 'android' : 'desktop';

            root.querySelectorAll('[data-ig-tab]').forEach((tab) => tab.addEventListener('click', () => show(tab.dataset.igTab)));
            // El reproductor carga con el JS de la app, que corre después de este script.
            document.addEventListener('demo-players:ready', () => show(initial), { once: true });
        })();
    </script>
@endsection
