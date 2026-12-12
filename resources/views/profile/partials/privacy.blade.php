<section class="pf-card pf-privacy" id="privacidad">
    <header class="pf-card-head tone-teal">
        <span class="pf-card-icon"><svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9.5 12.5 11 14l3.5-3.5"/></svg></span>
        <div>
            <h2>Privacidad y tus datos</h2>
            <p>La información de tu ganadería es tuya.</p>
        </div>
    </header>

    @if ($user->tenant_id && $user->can('billing.manage'))
        <div class="pf-export">
            <span class="pf-export-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9z"/><path d="M14 3v6h6M8 13l3 4M11 13l-3 4M14 13h3M14 17h3"/></svg></span>
            <div>
                <strong>Descarga todo en Excel</strong>
                <p>Fincas, potreros, animales, sanidad, reproducción, leche, movimientos, finanzas, recordatorios y usuarios: una hoja por tema.</p>
            </div>
            <a class="button button-primary" href="{{ route('profile.data-export') }}" data-no-loader>
                <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5"/><path d="M4 17v4h16v-4"/></svg>
                Descargar mis datos
            </a>
        </div>
    @else
        <p class="pf-note">El administrador de tu cuenta puede descargar toda la información de la ganadería desde su perfil.</p>
    @endif

    <ul class="pf-legal-links">
        <li><a href="{{ route('legal.terms') }}" target="_blank" rel="noopener">Términos de uso <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8"/></svg></a></li>
        <li><a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">Política de privacidad <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8"/></svg></a></li>
        @can('support.use')
            <li><a href="{{ route('support.create') }}">Pedir corrección o borrado de datos <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg></a></li>
        @endcan
    </ul>

    @if ($user->terms_accepted_at)
        <p class="pf-consent">Aceptaste los términos y la política de privacidad (versión {{ $user->terms_version }}) el {{ $user->terms_accepted_at->format('d/m/Y') }}.</p>
    @endif
</section>
