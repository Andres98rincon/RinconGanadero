@props(['title', 'description' => '', 'index' => false, 'application' => false])
{{-- Etiquetas para buscadores y para compartir: solo las páginas públicas se indexan. --}}
@php
    $siteName = config('app.name');
    $fullTitle = str_contains($title, $siteName) ? $title : $title.' | '.$siteName;
    $pageUrl = url()->current();
    $shareImage = asset('images/compartir.jpg');
    $structuredData = json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => $siteName,
        'description' => $description,
        'url' => $pageUrl,
        'image' => $shareImage,
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web, Android, iOS, Windows',
        'inLanguage' => 'es',
        'publisher' => ['@type' => 'Organization', 'name' => $siteName, 'logo' => asset('images/rincon-ganadero.png')],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
@endphp
<title>{{ $fullTitle }}</title>
@if ($index)
    <meta name="description" content="{{ $description }}">
    <meta name="robots" content="index, follow, max-image-preview:large">
    <link rel="canonical" href="{{ $pageUrl }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:locale" content="es_CO">
    <meta property="og:title" content="{{ $fullTitle }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $pageUrl }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Ternera en el potrero junto al nombre de {{ $siteName }}, software de gestión ganadera">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $fullTitle }}">
    <meta name="twitter:description" content="{{ $description }}">
    <meta name="twitter:image" content="{{ $shareImage }}">
    @if ($application)
        <script type="application/ld+json">{!! $structuredData !!}</script>
    @endif
@else
    <meta name="robots" content="noindex, nofollow">
@endif
