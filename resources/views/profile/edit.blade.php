@extends('layouts.app')

@section('title', 'Mi perfil')

@php
    $photoUrl = $user->getFirstMedia('profile-photo')?->getAvailableUrl(['optimized']);
    $roleNames = $user->roles->pluck('name')->map(fn (string $role) => (string) str($role)->replace(['-', '_'], ' ')->title());
    $usesGoogle = $user->auth_method === 'google';
@endphp

@section('content')
    <h1 class="visually-hidden">Mi perfil</h1>

    <section class="pf-hero" aria-label="Resumen de tu cuenta">
        <span class="profile-account-avatar pf-avatar">
            @if ($photoUrl)
                <img src="{{ $photoUrl }}" alt="">
            @else
                {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
            @endif
            <i class="pf-avatar-status" title="Cuenta activa"></i>
        </span>
        <div class="pf-hero-text">
            <span class="pf-eyebrow">Cuenta personal</span>
            <h2>{{ $user->name }}</h2>
            <p>
                <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                {{ $user->email }}
            </p>
            <div class="pf-badges">
                @foreach ($roleNames as $roleName)
                    <span class="pf-badge pf-badge-role">
                        <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/></svg>
                        {{ $roleName }}
                    </span>
                @endforeach
                <span class="pf-badge pf-badge-active"><i></i> Cuenta activa</span>
            </div>
        </div>
        <dl class="pf-hero-facts">
            <div>
                <dt>Fincas</dt>
                <dd>{{ $hasAllFarms ? 'Todas' : number_format($user->farms->count()) }}</dd>
            </div>
            <div>
                <dt>Miembro desde</dt>
                <dd>{{ $user->created_at?->translatedFormat('M Y') ?? '—' }}</dd>
            </div>
            <div>
                <dt>Acceso con</dt>
                <dd>{{ $usesGoogle ? 'Google' : 'Contraseña' }}</dd>
            </div>
        </dl>
    </section>

    <div class="pf-layout">
        <form class="pf-card" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data">
            @csrf
            @method('PUT')
            <header class="pf-card-head tone-green">
                <span class="pf-card-icon"><svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg></span>
                <div>
                    <h2>Información personal</h2>
                    <p>Estos datos identifican tu cuenta en Rincón Ganadero.</p>
                </div>
            </header>
            <div class="pf-fields">
                <div class="field">
                    <label for="name">Nombre completo *</label>
                    <span class="pf-input">
                        <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                        <input class="control" id="name" name="name" value="{{ old('name', $user->name) }}" autocomplete="name" maxlength="255" required>
                    </span>
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="email">Correo electrónico *</label>
                    <span class="pf-input">
                        <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <input class="control" id="email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="email" maxlength="255" required>
                    </span>
                    @error('email')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="pf-photo">
                    <x-image-upload
                        name="photo"
                        label="Foto de perfil"
                        :current-url="$photoUrl"
                        :alt="'Foto de perfil de '.$user->name"
                        remove-name="remove_photo"
                        remove-label="Eliminar la foto de perfil actual"
                    />
                </div>
            </div>
            <footer class="pf-card-foot">
                <button class="button button-primary" type="submit">
                    <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    Guardar cambios
                </button>
            </footer>
        </form>

        <div class="pf-side">
            <section class="pf-card">
                <header class="pf-card-head tone-blue">
                    <span class="pf-card-icon"><svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11l9-7 9 7v9a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1z"/></svg></span>
                    <div>
                        <h2>Mis fincas</h2>
                        <p>Fincas a las que tienes acceso.</p>
                    </div>
                </header>
                @if ($hasAllFarms)
                    <p class="pf-note">Como superadministrador tienes acceso a todas las fincas.</p>
                @elseif ($user->farms->isEmpty())
                    <p class="pf-note">Todavía no tienes fincas asignadas. Pídeselo a un administrador.</p>
                @else
                    <ul class="pf-farms">
                        @foreach ($user->farms as $farm)
                            <li><span aria-hidden="true">{{ mb_strtoupper(mb_substr($farm->name, 0, 1)) }}</span>{{ $farm->name }}</li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section class="pf-card pf-security">
                <header class="pf-card-head tone-amber">
                    <span class="pf-card-icon"><svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                    <div>
                        <h2>Cambiar contraseña</h2>
                        <p>Mínimo 12 caracteres, con mayúsculas, minúsculas y números.</p>
                    </div>
                </header>
                <form class="profile-password-form pf-fields" method="POST" action="{{ route('profile.password.update') }}" data-password-form>
                    @csrf
                    @method('PUT')
                    @foreach ([
                        ['current_password', 'Contraseña actual *', 'current-password'],
                        ['password', 'Nueva contraseña *', 'new-password'],
                        ['password_confirmation', 'Confirmar nueva contraseña *', 'new-password'],
                    ] as [$fieldName, $fieldLabel, $autocomplete])
                        <div class="field">
                            <label for="{{ $fieldName }}">{{ $fieldLabel }}</label>
                            <span class="pf-input">
                                <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M17 6l3 3M15 8l2 2"/></svg>
                                <input class="control" id="{{ $fieldName }}" name="{{ $fieldName }}" type="password" autocomplete="{{ $autocomplete }}" @if ($fieldName !== 'current_password') minlength="12" @endif required>
                                <button type="button" class="pf-eye" data-toggle-password aria-label="Mostrar contraseña" aria-pressed="false">
                                    <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
                                </button>
                            </span>
                            @if ($fieldName === 'password')
                                <span class="pf-strength" data-password-strength data-level="0" aria-live="polite"><i></i><i></i><i></i><i></i><small>Escribe la nueva contraseña</small></span>
                            @endif
                            @error($fieldName)<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                    @endforeach
                    <footer class="pf-card-foot">
                        <button class="button button-primary" type="submit">
                            <svg class="pf-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg>
                            Actualizar contraseña
                        </button>
                    </footer>
                </form>
            </section>

            @include('profile.partials.two-factor')

            @include('profile.partials.privacy')
        </div>
    </div>

    <script>
        document.querySelector('[data-copy-codes]')?.addEventListener('click', async (event) => {
            await navigator.clipboard?.writeText(event.currentTarget.dataset.copyCodes);
            event.currentTarget.textContent = 'Copiados ✓';
        });

        document.querySelectorAll('[data-toggle-password]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = button.parentElement.querySelector('input');
                const isVisible = input.type === 'text';
                input.type = isVisible ? 'password' : 'text';
                button.setAttribute('aria-pressed', String(! isVisible));
                button.setAttribute('aria-label', isVisible ? 'Mostrar contraseña' : 'Ocultar contraseña');
            });
        });

        const strength = document.querySelector('[data-password-strength]');
        document.getElementById('password')?.addEventListener('input', (event) => {
            const value = event.target.value;
            const checks = [value.length >= 12, /[a-z]/.test(value) && /[A-Z]/.test(value), /\d/.test(value), /[^A-Za-z0-9]/.test(value) || value.length >= 16];
            const level = value ? checks.filter(Boolean).length : 0;
            strength.dataset.level = String(level);
            strength.querySelector('small').textContent = ['Escribe la nueva contraseña', 'Débil', 'Regular', 'Buena', 'Muy segura'][level];
        });
    </script>
@endsection
