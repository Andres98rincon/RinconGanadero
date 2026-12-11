@extends('layouts.app')

@section('title', 'Crear cliente')

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('platform.index') }}">Plataforma</a> / Nuevo cliente</div>
            <h1>Crear cliente</h1>
            <p class="page-subtitle">Crea la cuenta, su usuario administrador y su primera finca. Útil para clientes que vendes por teléfono o en persona.</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="form-layout" method="POST" action="{{ route('platform.tenants.store') }}">
        @csrf
        <section class="form-panel">
            <div class="section-heading"><h2>Cuenta y finca</h2></div>
            <div class="field-grid">
                <div class="field">
                    <label for="account_name">Nombre de la ganadería o empresa *</label>
                    <input class="control" id="account_name" name="account_name" value="{{ old('account_name') }}" maxlength="120" required>
                    @error('account_name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="farm_name">Primera finca *</label>
                    <input class="control" id="farm_name" name="farm_name" value="{{ old('farm_name') }}" maxlength="120" required>
                    @error('farm_name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="municipality">Municipio</label>
                    <input class="control" id="municipality" name="municipality" value="{{ old('municipality') }}" maxlength="120">
                </div>
                <div class="field">
                    <label for="plan_id">Plan *</label>
                    <select class="control" id="plan_id" name="plan_id" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id', $defaultPlan?->id) === (string) $plan->id)>{{ $plan->name }}{{ $plan->is_free ? ' (gratis)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="trial_days">Días de prueba</label>
                    <input class="control" id="trial_days" name="trial_days" type="number" min="0" max="365" value="{{ old('trial_days', 0) }}">
                    <small class="field-hint">Solo aplica a planes de pago. Con 0, la cuenta queda esperando el primer pago.</small>
                    @error('trial_days')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>

            <div class="section-heading"><h2>Administrador de la cuenta</h2></div>
            <div class="field-grid">
                <div class="field">
                    <label for="name">Nombre completo *</label>
                    <input class="control" id="name" name="name" value="{{ old('name') }}" maxlength="255" required>
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="email">Correo *</label>
                    <input class="control" id="email" name="email" type="email" value="{{ old('email') }}" maxlength="255" required>
                    @error('email')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="phone">Celular / WhatsApp</label>
                    <input class="control" id="phone" name="phone" value="{{ old('phone') }}" maxlength="40">
                </div>
                <div class="field">
                    <label for="password">Contraseña inicial *</label>
                    <input class="control" id="password" name="password" type="password" autocomplete="new-password" required>
                    <small class="field-hint">Mínimo 12 caracteres con mayúsculas, minúsculas y números.</small>
                    @error('password')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirmar contraseña *</label>
                    <input class="control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                </div>
            </div>

            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('platform.index') }}">Cancelar</a>
                <button class="button button-primary" type="submit">Crear cliente</button>
            </div>
        </section>
    </form>
@endsection
