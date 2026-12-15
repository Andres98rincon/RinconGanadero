@extends('layouts.auth')

@section('title', 'Iniciar sesión')
@section('seo_title', 'Iniciar sesión | Rincón Ganadero, software de gestión ganadera')
@section('description', 'Software ganadero para llevar el inventario de animales, pesajes, producción de leche, reproducción, potreros y finanzas de tus fincas, incluso sin señal.')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">👋</span>
        <span class="eyebrow">Bienvenido de nuevo</span>
        <h2>Inicia sesión</h2>
        <p>Ingresa tus datos para administrar tu hato.</p>
    </div>

    @if (session('status'))
        <div class="auth-status" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="auth-error" role="alert">{{ session('error') }}</div>
    @endif
    @if (session('login_lockout_seconds'))
        @php($lockoutSeconds = (int) session('login_lockout_seconds'))
        <div class="auth-error auth-lockout" data-login-lockout="{{ $lockoutSeconds }}" role="alert">
            <span class="auth-lockout-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
            </span>
            <span>
                <strong>Inicio de sesión bloqueado temporalmente</strong>
                {{ $errors->first() }}
                <span class="auth-lockout-timer">Tiempo restante <b data-login-lockout-timer aria-live="off">{{ sprintf('%d:%02d', intdiv($lockoutSeconds, 60), $lockoutSeconds % 60) }}</b></span>
            </span>
        </div>
    @elseif ($errors->any())
        <div class="auth-error" data-validation-error role="alert">{{ $errors->first() }}</div>
    @endif

    <form class="auth-form" method="POST" action="{{ route('login') }}" @if (session('login_lockout_seconds')) data-login-locked @endif>
        @csrf
        <div class="field">
            <label for="email">Correo electrónico</label>
            <input class="control" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <div class="auth-label-row">
                <label for="password">Contraseña</label>
                <a href="{{ route('password.request') }}">¿La olvidaste?</a>
            </div>
            <input class="control" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <label class="auth-remember"><input type="checkbox" name="remember" value="1"> <span>Mantener mi sesión iniciada</span></label>
        <button class="button button-primary auth-submit" type="submit" @if (session('login_lockout_seconds')) disabled @endif>Entrar al panel <span aria-hidden="true">→</span></button>
    </form>

    @if (Route::has('signup'))
        <p class="auth-switch">¿Aún no tienes cuenta? <a href="{{ route('signup') }}">Crea tu cuenta gratis</a></p>
    @endif

    @if (session('login_lockout_seconds'))
        <script>
            (() => {
                const notice = document.querySelector('[data-login-lockout]');
                const timer = notice?.querySelector('[data-login-lockout-timer]');
                const submit = document.querySelector('[data-login-locked] .auth-submit');
                const unlockAt = Date.now() + Number(notice?.dataset.loginLockout ?? 0) * 1000;
                const tick = () => {
                    const seconds = Math.max(0, Math.ceil((unlockAt - Date.now()) / 1000));
                    if (timer) timer.textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
                    if (seconds > 0) return window.setTimeout(tick, 1000);
                    notice?.classList.add('is-unlocked');
                    if (timer) timer.parentElement.textContent = 'Ya puedes volver a intentarlo.';
                    if (submit) submit.disabled = false;
                };
                tick();
            })();
        </script>
    @endif

    @if (filled(config('services.google.client_id')) && filled(config('services.google.client_secret')))
        <div class="auth-divider"><span>o continúa con</span></div>
        @include('auth.partials.google-button')
        <p class="auth-switch">¿Primera vez? Con Google creas tu cuenta en un paso.</p>
    @endif
@endsection
