@extends('layouts.app')

@section('title', 'Modo campo')

@push('head')
    <link rel="stylesheet" href="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.18.3/dist/leaflet-geoman.css" integrity="sha384-gSVA7ZQriVGEfOMW54uY96acRPyZy0cleKq9KVWNxYYR+GWzYmr/o51k9iA5pfQA" crossorigin="anonymous">
    <script src="https://unpkg.com/@geoman-io/leaflet-geoman-free@2.18.3/dist/leaflet-geoman.min.js" integrity="sha384-poTDWI/tmUEt0KLQICK55no+TBavCdngfb6kTay+hdEmU0SkVrXiYpu8OBDmAHf3" crossorigin="anonymous" defer></script>
@endpush

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Sin conexión</div>
            <h1>Modo campo</h1>
            <p class="page-subtitle">Consulta y registra la finca descargada aunque no haya señal. Todo se sincroniza solo al volver la conexión.</p>
        </div>
    </div>

    <div class="field-app" data-field-app>
        <p class="field-muted">Cargando los datos guardados en este dispositivo…</p>
    </div>
    <noscript><p class="notice">El modo campo necesita JavaScript activado.</p></noscript>
@endsection
