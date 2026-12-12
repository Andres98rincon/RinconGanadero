@extends('layouts.auth')

@section('title', 'Acepta tu invitación')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">🤝</span>
        <span class="eyebrow">Invitación</span>
        <h2>Únete a {{ $invitedUser->tenant?->name ?? config('app.name') }}</h2>
        <p>
            {{ $invitedUser->inviter?->name ?? 'El administrador' }} te invitó como
            <strong>{{ $invitedUser->roles->pluck('name')->map(fn (string $role) => (string) str($role)->replace(['-', '_'], ' ')->title())->join(', ') ?: 'colaborador' }}</strong>@if ($invitedUser->farms->isNotEmpty()) en {{ $invitedUser->farms->pluck('name')->join(', ', ' y ') }}@endif.
        </p>
    </div>

    <div class="google-identity" aria-label="Cuenta invitada">
        <span class="google-identity-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($invitedUser->name, 0, 1)) }}</span>
        <div>
            <strong>{{ $invitedUser->email }}</strong>
            <small>{{ $invitedUser->name }}</small>
        </div>
    </div>

    @if ($errors->any())
        <div class="auth-error" data-validation-error role="alert">{{ $errors->first() }}</div>
    @endif

    @include('auth.partials.google-button', ['label' => 'Aceptar con Google'])
    @if (filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
        <p class="field-hint auth-google-hint">Usa la cuenta de Google de {{ $invitedUser->email }}.</p>
        <div class="auth-divider"><span>o crea una contraseña</span></div>
    @endif

    <form class="auth-form" method="POST" action="{{ $acceptUrl }}">
        @csrf
        <div class="field">
            <label for="password">Crea tu contraseña</label>
            <input class="control" id="password" name="password" type="password" autocomplete="new-password" minlength="12" required autofocus>
            <small class="field-hint">Mínimo 12 caracteres, con mayúsculas, minúsculas y números.</small>
        </div>
        <div class="field">
            <label for="password_confirmation">Confirmar contraseña</label>
            <input class="control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
        </div>
        <label class="auth-remember"><input type="checkbox" name="terms" value="1" @checked(old('terms')) required> <span>Acepto los <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">términos de uso</a> y autorizo el tratamiento de mis datos según la <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">política de privacidad</a>.</span></label>
        <button class="button button-primary auth-submit" type="submit">Aceptar y entrar <span aria-hidden="true">→</span></button>
    </form>
@endsection
