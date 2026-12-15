@php
    $scene = match (true) {
        in_array($status, [401, 403, 419, 429], true) => 'gate',
        $status >= 500 => 'fence',
        default => 'tag',
    };
    $note = [
        403 => 'El broche de este corral está cerrado para tu usuario.',
        404 => 'Revisamos el potrero completo y esta chapeta no aparece.',
        500 => 'La tormenta nos tumbó un tramo de la cerca.',
    ][$status] ?? null;
    $credit = [
        'tag' => 'Foto: Cvmontuy, CC BY-SA 4.0',
        'gate' => 'Foto: Scott Bauer, USDA ARS',
        'fence' => 'Foto: Jayan.thanal, CC BY-SA 4.0',
    ][$scene];
    $themeColor = ['tag' => '#f0c967', 'gate' => '#0c291f', 'fence' => '#173a4d'][$scene];
    $canRetry = $scene === 'fence' && request()->isMethod('GET');
    $hasFonts = is_file(public_path('build/fonts-manifest.json')) || is_file(public_path('hot'));
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="{{ $themeColor }}">
    <meta name="robots" content="noindex">
    <meta name="application-name" content="{{ config('app.name') }}">
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48" type="image/x-icon">
    <link rel="icon" href="{{ asset('images/rincon-ganadero.png') }}" type="image/png">
    <title>{{ $title ?? 'No pudimos completar la operación' }} ({{ $status }}) | {{ config('app.name') }}</title>
    @if ($hasFonts)
        @fonts
    @endif
    {{-- Todo va aquí para que la página se vea bien aunque falle el resto de la aplicación. --}}
    <style>
        @view-transition { navigation: auto; }
        :root { --tag: #f0c967; --tag-ink: #211b04; --ink: #15241c; --ease: cubic-bezier(.16, 1, .3, 1); }
        * { box-sizing: border-box; }
        body { display: grid; min-height: 100vh; min-height: 100svh; margin: 0; grid-template-rows: auto 1fr auto; overflow-x: hidden; background: var(--ground); color: var(--fg); font-family: 'Encode Sans', ui-sans-serif, system-ui, sans-serif; font-size: 18px; line-height: 1.5; -webkit-font-smoothing: antialiased; }
        body.is-tag { --ground: #f0c967; --fg: #15241c; --soft: #4c3f0c; }
        body.is-gate { --ground: #0c291f; --fg: #fff; --soft: #c5d6cc; }
        body.is-fence { --ground: #173a4d; --fg: #fff; --soft: #c9dae3; }
        ::selection { background: var(--ink); color: var(--tag); }
        .is-gate ::selection, .is-fence ::selection { background: var(--tag); color: var(--tag-ink); }

        .top { position: relative; z-index: 3; padding: clamp(18px, 3vw, 34px) clamp(20px, 5vw, 72px) 0; }
        .brand { display: inline-flex; align-items: center; gap: 12px; color: inherit; font-family: 'Encode Sans Expanded', 'Encode Sans', system-ui, sans-serif; font-size: 21px; font-weight: 700; text-decoration: none; }
        .brand img { width: 42px; height: 46px; border-radius: 6px; object-fit: cover; }

        .copy { position: relative; z-index: 3; align-self: center; width: min(100%, 660px); padding: 32px clamp(20px, 5vw, 72px) 64px; }
        .copy > * { animation: rise .8s var(--ease) both; }
        .copy > :nth-child(2) { animation-delay: .08s; }
        .copy > :nth-child(3) { animation-delay: .14s; }
        .copy > :nth-child(4) { animation-delay: .2s; }
        h1 { margin: 0 0 20px; font-family: 'Encode Sans Expanded', 'Encode Sans', system-ui, sans-serif; font-size: clamp(34px, 4.3vw, 62px); font-weight: 700; letter-spacing: -.02em; line-height: 1.06; text-wrap: balance; }
        .copy p { max-width: 44ch; margin: 0 0 10px; text-wrap: pretty; }
        .note { font-size: 20px; font-weight: 600; }
        .message { color: var(--soft); }
        .actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 28px; }
        .action { display: inline-flex; min-height: 50px; align-items: center; justify-content: center; padding: 0 22px; border: 2px solid currentColor; border-radius: 10px; background: transparent; color: var(--fg); font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; transition: background .15s ease, color .15s ease, transform .2s var(--ease); }
        .action:hover { background: var(--fg); color: var(--ground); }
        .action:active { transform: translateY(1px) scale(.985); }
        .action:focus-visible, .brand:focus-visible { outline: 3px solid var(--fg); outline-offset: 4px; }
        .action-main { border-color: var(--tag); background: var(--tag); color: var(--tag-ink); font-weight: 700; }
        .action-main:hover { border-color: #f6db89; background: #f6db89; color: var(--tag-ink); }
        .is-tag .action-main { border-color: var(--ink); background: var(--ink); color: #fff; }
        .is-tag .action-main:hover { border-color: #26402f; background: #26402f; color: #fff; }

        .credit { position: relative; z-index: 3; margin: 0; padding: 0 clamp(20px, 5vw, 72px) 18px; color: var(--soft); font-size: 13px; }

        .scene { position: absolute; z-index: 1; right: 0; bottom: 0; margin: 0; pointer-events: none; }
        .scene text { fill: #15241c; font-family: 'Arial Narrow', 'Roboto Condensed', Arial, sans-serif; font-weight: 700; }
        .scene-land { position: absolute; right: 0; bottom: 0; left: 0; width: 100%; }

        /* 404 */
        .scene-tag { height: min(94vh, 72vw); aspect-ratio: 560 / 505; animation: slide-in 1.1s var(--ease) both; }
        .scene-tag-cow { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: contain; object-position: 0 100%; transform: scaleX(-1); }
        .scene-tag-chapeta { position: absolute; top: 57%; left: 50.5%; width: 24%; transform-origin: 50% 12%; animation: swing-settle 4.2s ease-out .5s both, sway 6s ease-in-out 4.7s infinite; }
        .scene-tag-chapeta text { font-size: 92px; letter-spacing: -2px; }

        /* 403 */
        .scene-gate { width: min(62vw, 980px); height: min(80vh, 720px); }
        .scene-gate .scene-land, .scene-fence .scene-land { left: auto; width: 100vw; height: 46%; }
        .scene-gate-bull { position: absolute; right: 18%; bottom: 13%; width: 58%; animation: rise .9s var(--ease) .15s both; }
        .scene-gate-wood { position: absolute; right: 2%; bottom: 0; width: 96%; animation: rise 1s var(--ease) .25s both; }
        .scene-gate-plate text { font-size: 82px; }
        .scene-gate-lock { transform-box: fill-box; transform-origin: 50% 0; animation: lock-rattle 1.1s ease 1.2s both; }

        /* 500 */
        .scene-fence { width: min(62vw, 980px); height: min(86vh, 780px); }
        .scene-rain { position: absolute; right: 0; top: -14vh; width: 100vw; height: 110%; animation: rain 1.1s linear infinite; }
        .scene-fence-cow { position: absolute; right: 29%; bottom: 16%; width: 42%; animation: wander 1.6s var(--ease) .1s both; }
        .scene-fence-wires { position: absolute; right: 0; bottom: 0; width: 100%; }
        .scene-fence-tag { transform-box: fill-box; transform-origin: 50% 4%; animation: swing-settle 4.2s ease-out .5s both, sway 5s ease-in-out 4.7s infinite; }
        .scene-fence-tag text { font-size: 58px; }
        .scene-wire { transform-origin: 258px 190px; animation: sway 4.5s ease-in-out infinite; }
        .scene-wire-b { animation-delay: -1.6s; }
        .scene-wire-c { transform-origin: 694px 150px; animation-delay: -2.8s; }

        @keyframes rise { from { opacity: 0; transform: translateY(22px); } }
        @keyframes slide-in { from { transform: translateX(14%); } }
        @keyframes wander { from { opacity: 0; transform: translateX(-60px); } }
        @keyframes swing-settle { 0% { transform: rotate(26deg); } 18% { transform: rotate(-18deg); } 38% { transform: rotate(12deg); } 58% { transform: rotate(-7deg); } 78% { transform: rotate(3deg); } 100% { transform: rotate(0); } }
        @keyframes sway { 0%, 100% { transform: rotate(0); } 30% { transform: rotate(2.2deg); } 70% { transform: rotate(-2.2deg); } }
        @keyframes lock-rattle { 0%, 100% { transform: rotate(0); } 15% { transform: rotate(13deg); } 32% { transform: rotate(-11deg); } 50% { transform: rotate(7deg); } 70% { transform: rotate(-4deg); } }
        @keyframes rain { from { transform: translate(10px, -34px); opacity: .7; } 50% { opacity: 1; } to { transform: translate(-10px, 34px); opacity: .7; } }

        @media (max-width: 820px) {
            body { font-size: 17px; }
            .copy { align-self: start; padding-top: 30px; padding-bottom: 20px; }
            h1 { margin-bottom: 14px; font-size: clamp(29px, 8.4vw, 46px); }
            .note { font-size: 18px; }
            .actions { margin-top: 20px; }
            .action { flex: 1 1 auto; }
            .scene { position: relative; justify-self: end; align-self: end; grid-row: 3 / span 2; grid-column: 1; }
            .credit { grid-row: 4; grid-column: 1; padding-bottom: 12px; font-size: 12px; }
            body { grid-template-rows: auto auto 1fr auto; }
            .scene-tag { width: min(100vw, 460px); height: auto; }
            .scene-gate, .scene-fence { width: 100%; height: 330px; }
            .scene-gate-bull { right: 17%; bottom: 12%; width: min(62%, 320px); }
            .scene-gate-wood, .scene-fence-wires { right: 50%; width: max(100%, 480px); margin-right: calc(max(100vw, 480px) / -2); }
            .scene-fence-cow { width: min(44%, 240px); bottom: 20%; }
            .scene-rain { top: -60vh; height: 130vh; }
            .is-gate .credit, .is-fence .credit { color: #fff; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }
    </style>
</head>
<body class="is-{{ $scene }}">
    <header class="top">
        <a class="brand" href="{{ route('login') }}"><img src="{{ asset('images/rincon-ganadero.png') }}" alt="">Rincón Ganadero</a>
    </header>

    <main class="copy">
        <h1>{{ $title ?? 'No pudimos completar la operación' }}</h1>
        @if ($note)
            <p class="note">{{ $note }}</p>
        @endif
        <p class="message" role="alert">{{ $message }}</p>
        <div class="actions">
            @if ($canRetry)
                <a class="action action-main" href="{{ request()->fullUrl() }}">Intentar de nuevo</a>
                <a class="action" href="{{ route('login') }}">Ir al inicio</a>
            @else
                <a class="action action-main" href="{{ route('login') }}">Ir al inicio</a>
                <button class="action" type="button" data-back hidden>Volver</button>
            @endif
        </div>
    </main>

    @include('errors.scenes.'.$scene)

    <p class="credit">{{ $credit }}</p>

    <script>
        (() => {
            const back = document.querySelector('[data-back]');
            if (!back || window.history.length < 2) return;
            back.hidden = false;
            back.addEventListener('click', () => window.history.back());
        })();
    </script>
</body>
</html>
