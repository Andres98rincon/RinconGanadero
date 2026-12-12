@extends('layouts.auth')

@section('title', 'Termina de crear tu cuenta')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">🐄</span>
        <span class="eyebrow">Último paso</span>
        <h2>Termina de crear tu cuenta</h2>
        <p>
            Google ya confirmó tu correo. Cuéntanos de tu ganadería y entras de una vez.
            @if ($plan && ! $plan->is_free && $plan->trial_days > 0)
                Tienes {{ $plan->trial_days }} días de prueba del plan {{ $plan->name }}, sin tarjeta.
            @endif
        </p>
    </div>

    <div class="google-identity" aria-label="Cuenta de Google">
        <span class="google-identity-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($pending['name'] ?: $pending['email'], 0, 1)) }}</span>
        <div>
            <strong>{{ $pending['email'] }}</strong>
            <small>Correo confirmado por Google ✓</small>
        </div>
    </div>

    @if ($errors->any())
        <div class="auth-error" data-validation-error role="alert">{{ $errors->first() }}</div>
    @endif

    <form class="auth-form" method="POST" action="{{ route('signup.google.store') }}">
        @csrf
        <div class="field">
            <label for="name">Tu nombre completo</label>
            <input class="control" id="name" name="name" value="{{ old('name', $pending['name']) }}" autocomplete="name" maxlength="255" required>
        </div>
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
            <label for="phone">Celular o WhatsApp (opcional)</label>
            <input class="control" id="phone" name="phone" type="tel" value="{{ old('phone') }}" autocomplete="tel" maxlength="40">
        </div>
        <div aria-hidden="true" style="position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden;">
            <label for="website">No llenes este campo</label>
            <input id="website" name="website" type="text" value="" tabindex="-1" autocomplete="off">
        </div>
        <label class="auth-remember"><input type="checkbox" name="terms" value="1" @checked(old('terms')) required> <span>Acepto los <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">términos de uso</a> y autorizo el tratamiento de mis datos según la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">política de privacidad</a>.</span></label>
        <button class="button button-primary auth-submit" type="submit">Crear mi cuenta <span aria-hidden="true">→</span></button>
    </form>

    <p class="auth-switch"><a href="{{ route('login') }}">Usar otra cuenta</a></p>
@endsection
