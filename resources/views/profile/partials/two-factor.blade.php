@php
    $twoFactorActive = $user->hasEnabledTwoFactorAuthentication();
    $twoFactorPending = filled($user->two_factor_secret) && ! $twoFactorActive;
@endphp

<section class="pf-card tf-card" id="dos-pasos">
    <header class="pf-card-head tone-green">
        <span class="pf-card-icon"><svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><path d="M9.5 12l1.8 1.8L15 10"/><path d="M11 18.5h2"/></svg></span>
        <div>
            <h2>Verificación en dos pasos</h2>
            <p>Además de {{ $user->auth_method === 'google' ? 'Google' : 'tu contraseña' }}, pide un código del celular al entrar.</p>
        </div>
        <span @class(['tf-status', 'is-on' => $twoFactorActive])>{{ $twoFactorActive ? 'Activa' : ($twoFactorPending ? 'Por confirmar' : 'Apagada') }}</span>
    </header>

    @error('two_factor_code')<div class="tf-alert" role="alert">{{ $message }}</div>@enderror
    @error('code')<div class="tf-alert" role="alert">{{ $message }}</div>@enderror

    @if ($twoFactorActive)
        <p class="tf-text">Cada vez que entres te pediremos el código de 6 dígitos de tu aplicación de autenticación (Google Authenticator, Microsoft Authenticator o similar). Si pierdes el celular, entra con un código de respaldo.</p>

        @if (session('show_recovery_codes'))
            <div class="tf-codes" data-recovery-codes>
                <strong>Tus códigos de respaldo</strong>
                <p>Cada uno sirve una sola vez. Guárdalos en un lugar seguro (anótalos o haz una captura): es la única vez que los mostramos.</p>
                <ol>
                    @foreach ($user->recoveryCodes() as $recoveryCode)
                        <li><code>{{ $recoveryCode }}</code></li>
                    @endforeach
                </ol>
                <button class="button button-secondary" type="button" data-copy-codes="{{ implode("\n", $user->recoveryCodes()) }}">Copiar códigos</button>
            </div>
        @endif

        <form class="tf-confirm" method="POST" action="{{ route('profile.two-factor.recovery-codes') }}">
            @csrf
            <details class="tf-details">
                <summary>Generar códigos de respaldo nuevos</summary>
                <label for="tf-regenerate-code">Código actual de la aplicación o un código de respaldo</label>
                <div class="tf-inline">
                    <input class="control" id="tf-regenerate-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="32" required>
                    <button class="button button-secondary" type="submit">Generar</button>
                </div>
            </details>
        </form>

        <form class="tf-confirm" method="POST" action="{{ route('profile.two-factor.destroy') }}">
            @csrf
            @method('DELETE')
            <details class="tf-details">
                <summary class="tf-danger">Desactivar la verificación en dos pasos</summary>
                <label for="tf-disable-code">Para desactivarla, escribe el código actual de la aplicación o un código de respaldo</label>
                <div class="tf-inline">
                    <input class="control" id="tf-disable-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="32" required>
                    <button class="button tf-button-danger" type="submit">Desactivar</button>
                </div>
            </details>
        </form>
    @elseif ($twoFactorPending)
        <ol class="tf-steps">
            <li>Instala en tu celular <strong>Google Authenticator</strong> o <strong>Microsoft Authenticator</strong>.</li>
            <li>En la aplicación toca <strong>+</strong> y escanea este código.</li>
            <li>Escribe aquí el código de 6 dígitos que aparece.</li>
        </ol>
        <div class="tf-setup">
            <div class="tf-qr" aria-label="Código QR para la aplicación de autenticación">{!! $user->twoFactorQrCodeSvg() !!}</div>
            <div class="tf-key">
                <small>¿No puedes escanear? Escribe esta clave en la aplicación:</small>
                <code>{{ trim(chunk_split(decrypt($user->two_factor_secret), 4, ' ')) }}</code>
            </div>
        </div>
        <form class="tf-confirm" method="POST" action="{{ route('profile.two-factor.confirm') }}">
            @csrf
            <label for="tf-code">Código de 6 dígitos</label>
            <div class="tf-inline">
                <input class="control tf-code-input" id="tf-code" name="code" inputmode="numeric" pattern="[0-9 ]*" autocomplete="one-time-code" maxlength="7" required autofocus>
                <button class="button button-primary" type="submit">Confirmar y activar</button>
            </div>
        </form>
        <form method="POST" action="{{ route('profile.two-factor.destroy') }}">
            @csrf
            @method('DELETE')
            <button class="tf-link" type="submit">Cancelar</button>
        </form>
    @else
        <p class="tf-text">Si alguien llega a conocer tu {{ $user->auth_method === 'google' ? 'cuenta de Google' : 'contraseña' }}, igual no podrá entrar sin tu celular. Recomendado para dueños y administradores.</p>
        <form method="POST" action="{{ route('profile.two-factor.store') }}">
            @csrf
            <footer class="pf-card-foot">
                <button class="button button-primary" type="submit">Activar verificación en dos pasos</button>
            </footer>
        </form>
    @endif
</section>
