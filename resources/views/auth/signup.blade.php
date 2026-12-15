@extends('layouts.auth')

@section('title', 'Crear cuenta')
@section('seo_title', 'Crear cuenta gratis | Rincón Ganadero, software ganadero')
@section('description', 'Crea gratis la cuenta de tu ganadería y registra animales, pesajes, ordeños, partos y gastos desde el celular o el computador, con o sin internet.')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">🐄</span>
        <span class="eyebrow">Empieza gratis</span>
        <h2>Crea la cuenta de tu ganadería</h2>
        <p>
            @if ($plan && ! $plan->is_free && $plan->trial_days > 0)
                Tienes {{ $plan->trial_days }} días de prueba del plan {{ $plan->name }}, sin tarjeta.
            @else
                Empiezas en el plan {{ $plan?->name ?? 'gratuito' }}. Puedes mejorar tu plan cuando quieras.
            @endif
        </p>
    </div>

    @if ($errors->any())
        <div class="auth-error" data-validation-error role="alert">{{ $errors->first() }}</div>
    @endif

    @if (filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
        @include('auth.partials.google-button', ['label' => 'Crear cuenta con Google'])
        <p class="field-hint auth-google-hint">La forma más rápida: sin contraseña y sin esperar el correo de confirmación.</p>
        <div class="auth-divider"><span>o con tu correo</span></div>
    @endif

    <form class="auth-form" method="POST" action="{{ route('signup.store') }}">
        @csrf
        <div class="field">
            <label for="account_name">Nombre de tu ganadería o empresa</label>
            <input class="control" id="account_name" name="account_name" value="{{ old('account_name') }}" maxlength="120" required autofocus>
        </div>
        <div class="field">
            <label for="farm_name">Nombre de tu finca</label>
            <input class="control" id="farm_name" name="farm_name" value="{{ old('farm_name') }}" maxlength="120" required>
        </div>
        <div class="field">
            <label for="municipality">Municipio (opcional)</label>
            <input class="control" id="municipality" name="municipality" value="{{ old('municipality') }}" maxlength="120">
        </div>
        <div class="field">
            <label for="name">Tu nombre completo</label>
            <input class="control" id="name" name="name" value="{{ old('name') }}" autocomplete="name" maxlength="255" required>
        </div>
        <div class="field">
            <label for="email">Correo electrónico</label>
            <input class="control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" maxlength="255" required>
        </div>
        <div class="field">
            <label for="phone">Celular o WhatsApp (opcional)</label>
            <input class="control" id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="40">
        </div>
        <div class="field">
            <label for="password">Contraseña</label>
            <input class="control" id="password" name="password" type="password" autocomplete="new-password" required>
            <small class="field-hint">Mínimo 12 caracteres, con mayúsculas, minúsculas y números.</small>
        </div>
        <div class="field">
            <label for="password_confirmation">Confirmar contraseña</label>
            <input class="control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <div aria-hidden="true" style="position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden;">
            <label for="website">No llenes este campo</label>
            <input id="website" name="website" type="text" value="" tabindex="-1" autocomplete="off">
        </div>
        <p class="field-hint">Te enviaremos un correo para confirmar que es tuyo antes de entrar.</p>
        <label class="auth-remember"><input type="checkbox" name="terms" value="1" @checked(old('terms')) required> <span>Acepto los <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">términos de uso</a> y autorizo el tratamiento de mis datos según la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">política de privacidad</a>.</span></label>
        <button class="button button-primary auth-submit" type="submit">Crear mi cuenta <span aria-hidden="true">→</span></button>
    </form>

    <p class="auth-switch">¿Ya tienes cuenta? <a href="{{ route('login') }}">Inicia sesión</a></p>
@endsection
