@extends('layouts.app')

@section('title', 'Plataforma · Configuración')

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Configuración del negocio</h1>
            <p class="page-subtitle">Tus datos de facturación y las instrucciones de pago que ven tus clientes en "Mi plan".</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="form-layout" method="POST" action="{{ route('platform.settings.update') }}">
        @csrf
        @method('PUT')
        <section class="form-panel">
            <div class="field-grid">
                @foreach ($fields as $key => $field)
                    <div class="field {{ $field['type'] === 'textarea' ? 'field-wide' : '' }}">
                        <label for="{{ $key }}">{{ $field['label'] }}</label>
                        @if ($field['type'] === 'textarea')
                            <textarea class="control" id="{{ $key }}" name="{{ $key }}" rows="5" maxlength="2000">{{ old($key, $values[$key] ?? '') }}</textarea>
                        @else
                            <input class="control" id="{{ $key }}" name="{{ $key }}" type="{{ $field['type'] }}" value="{{ old($key, $values[$key] ?? '') }}" maxlength="255">
                        @endif
                        @if ($field['hint'] ?? null)<small class="field-hint">{{ $field['hint'] }}</small>@endif
                        @error($key)<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                @endforeach
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">Guardar configuración</button>
            </div>
        </section>
    </form>
@endsection
