<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0f2a21">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48" type="image/x-icon">
    <link rel="icon" href="{{ asset('images/rincon-ganadero.png') }}" type="image/png">
    <x-seo :title="trim($__env->yieldContent('title'))" :description="trim($__env->yieldContent('description'))" index />
    <x-theme-script />
    @fonts
    @vite(['resources/css/app.css'])
</head>
<body class="lg-body">
    @php
        $legal = config('legal');
        $updatedAt = \Illuminate\Support\Carbon::parse($legal['updated_at'])->locale('es')->translatedFormat('j \d\e F \d\e Y');
    @endphp

    <header class="lg-top">
        <a class="lg-brand" href="{{ auth()->check() ? route('dashboard') : route('login') }}">
            <img src="{{ asset('images/rincon-ganadero.png') }}" alt="" width="40" height="40">
            <span><strong>{{ config('app.name') }}</strong><small>Gestión ganadera</small></span>
        </a>
        <nav class="lg-top-nav" aria-label="Documentos legales">
            <a href="{{ route('legal.terms') }}" @class(['is-active' => request()->routeIs('legal.terms')])>Términos de uso</a>
            <a href="{{ route('legal.privacy') }}" @class(['is-active' => request()->routeIs('legal.privacy')])>Privacidad</a>
        </nav>
    </header>

    <main class="lg-main">
        <section class="lg-hero">
            <span class="lg-kicker">@yield('kicker')</span>
            <h1>@yield('title')</h1>
            <p>@yield('description')</p>
            <span class="lg-updated">Última actualización: {{ $updatedAt }} · Versión {{ $legal['version'] }}</span>
        </section>

        <div class="lg-layout">
            <aside class="lg-toc" aria-label="Contenido">
                <strong>Contenido</strong>
                <ol>@yield('toc')</ol>
            </aside>

            <article class="lg-doc">
                @yield('content')

                <section class="lg-contact" id="contacto">
                    <h2>¿Dudas? Escríbenos</h2>
                    <dl>
                        <div><dt>Responsable</dt><dd>{{ $legal['company'] }}</dd></div>
                        @if ($legal['tax_id'])<div><dt>NIT / Documento</dt><dd>{{ $legal['tax_id'] }}</dd></div>@endif
                        @if ($legal['address'] || $legal['city'])<div><dt>Dirección</dt><dd>{{ collect([$legal['address'], $legal['city']])->filter()->implode(', ') }}</dd></div>@endif
                        @if ($legal['email'])<div><dt>Correo</dt><dd><a href="mailto:{{ $legal['email'] }}">{{ $legal['email'] }}</a></dd></div>@endif
                        @if ($legal['phone'])<div><dt>Teléfono</dt><dd>{{ $legal['phone'] }}</dd></div>@endif
                    </dl>
                </section>
            </article>
        </div>
    </main>

    <footer class="lg-foot">
        <span>© {{ now()->year }} {{ $legal['company'] }}</span>
        <a href="{{ route('legal.terms') }}">Términos de uso</a>
        <a href="{{ route('legal.privacy') }}">Política de privacidad</a>
    </footer>
</body>
</html>
