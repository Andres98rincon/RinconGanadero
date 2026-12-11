@extends('layouts.auth')

@section('title', 'Verificación en dos pasos')

@section('content')
    <div class="auth-heading">
        <span class="auth-icon" aria-hidden="true">📱</span>
        <span class="eyebrow">Verificación en dos pasos</span>
        <h2>Escribe el código de tu celular</h2>
        <p data-tf-hint>Abre tu aplicación de autenticación y escribe el código de 6 dígitos de HatoSoft.</p>
    </div>

    @if ($errors->any())
        <div class="auth-error" data-validation-error role="alert">El código no es válido o ya venció. Usa el código más reciente.</div>
    @endif

    <form class="auth-form" method="POST" action="{{ route('two-factor.login.store') }}" data-tf-form>
        @csrf
        <div class="field" data-tf-mode="code">
            <label for="code">Código de 6 dígitos</label>
            <input class="control tf-code-input" id="code" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="6" autocomplete="one-time-code" autofocus>
        </div>
        <div class="field" data-tf-mode="recovery" hidden>
            <label for="recovery_code">Código de respaldo</label>
            <input class="control" id="recovery_code" name="recovery_code" autocomplete="off" maxlength="32" disabled>
        </div>
        <button class="button button-primary auth-submit" type="submit">Entrar <span aria-hidden="true">→</span></button>
    </form>

    <p class="auth-switch"><button class="tf-link" type="button" data-tf-toggle>¿Perdiste el celular? Usa un código de respaldo</button></p>
    <a class="auth-back-link" href="{{ route('login') }}">← Volver a iniciar sesión</a>

    <script>
        (() => {
            const toggle = document.querySelector('[data-tf-toggle]');
            const code = document.querySelector('[data-tf-mode="code"]');
            const recovery = document.querySelector('[data-tf-mode="recovery"]');
            const hint = document.querySelector('[data-tf-hint]');
            toggle.addEventListener('click', () => {
                const useRecovery = recovery.hidden;
                recovery.hidden = ! useRecovery;
                code.hidden = useRecovery;
                recovery.querySelector('input').disabled = ! useRecovery;
                code.querySelector('input').disabled = useRecovery;
                (useRecovery ? recovery : code).querySelector('input').focus();
                toggle.textContent = useRecovery ? 'Usar el código del celular' : '¿Perdiste el celular? Usa un código de respaldo';
                hint.textContent = useRecovery ? 'Escribe uno de los códigos de respaldo que guardaste al activar la verificación. Cada uno sirve una sola vez.' : 'Abre tu aplicación de autenticación y escribe el código de 6 dígitos de HatoSoft.';
            });
            const input = code.querySelector('input');
            input.addEventListener('input', () => {
                input.value = input.value.replace(/\D/g, '').slice(0, 6);
                if (input.value.length === 6) { input.form.requestSubmit(); }
            });
        })();
    </script>
@endsection
