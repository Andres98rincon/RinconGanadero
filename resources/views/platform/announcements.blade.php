@extends('layouts.app')

@section('title', 'Plataforma · Avisos')

@section('content')
    @php($audienceLabels = ['all' => 'Todos los clientes', 'plan' => 'Un plan', 'state' => 'Un estado', 'tenant' => 'Un cliente'])

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Enviar aviso general</h1>
            <p class="page-subtitle">Llega a la campana de notificaciones de tus clientes: novedades, mantenimientos, promociones o recordatorios de pago.</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="form-layout" method="POST" action="{{ route('platform.announcements.store') }}" data-announcement-form>
        @csrf
        <section class="form-panel">
            <div class="field-grid">
                <div class="field">
                    <label for="audience">¿A quién? *</label>
                    <select class="control" id="audience" name="audience" required data-audience>
                        @foreach ($audienceLabels as $key => $label)
                            <option value="{{ $key }}" @selected(old('audience', 'all') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('audience')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field" data-audience-field="plan">
                    <label for="plan_id">Plan</label>
                    <select class="control" id="plan_id" name="plan_id">
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id') === (string) $plan->id)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                    @error('plan_id')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field" data-audience-field="state">
                    <label for="state">Estado de la suscripción</label>
                    <select class="control" id="state" name="state">
                        @foreach ($states as $key => $label)
                            <option value="{{ $key }}" @selected(old('state') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('state')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field" data-audience-field="tenant">
                    <label for="tenant_id">Cliente</label>
                    <select class="control" id="tenant_id" name="tenant_id">
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}" @selected((string) old('tenant_id') === (string) $tenant->id)>{{ $tenant->name }}</option>
                        @endforeach
                    </select>
                    @error('tenant_id')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="recipients">Usuarios *</label>
                    <select class="control" id="recipients" name="recipients" required>
                        <option value="all" @selected(old('recipients', 'all') === 'all')>Todos los usuarios de la cuenta</option>
                        <option value="admins" @selected(old('recipients') === 'admins')>Solo administradores</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="title">Título *</label>
                <input class="control" id="title" name="title" value="{{ old('title') }}" maxlength="120" required>
                @error('title')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field">
                <label for="body">Mensaje *</label>
                <textarea class="control" id="body" name="body" rows="4" maxlength="1000" required>{{ old('body') }}</textarea>
                @error('body')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="field">
                <label for="url">Enlace (opcional, https)</label>
                <input class="control" id="url" name="url" type="url" value="{{ old('url') }}" maxlength="255" placeholder="https://">
                @error('url')<span class="field-error">{{ $message }}</span>@enderror
            </div>
            <div class="form-actions">
                <button class="button button-primary" type="submit">📣 Enviar aviso</button>
            </div>
        </section>
    </form>

    <section class="table-wrap" aria-label="Avisos enviados">
        <div class="section-heading"><h2>Últimos avisos enviados</h2></div>
        @if ($history->isEmpty())
            <div class="empty-state"><strong>Aún no has enviado avisos.</strong></div>
        @else
            <table class="data-table">
                <thead><tr><th>Fecha</th><th>Título</th><th>Para</th><th>Usuarios</th></tr></thead>
                <tbody>
                    @foreach ($history as $item)
                        <tr>
                            <td>{{ $item->created_at?->format('d/m/Y H:i') }}</td>
                            <td><strong>{{ $item->properties['title'] ?? $item->description }}</strong></td>
                            <td>{{ $audienceLabels[$item->properties['audience'] ?? 'all'] ?? '—' }}{{ ($item->properties['recipients'] ?? '') === 'admins' ? ' · solo administradores' : '' }}</td>
                            <td>{{ $item->properties['users'] ?? 0 }} en {{ $item->properties['tenants'] ?? 0 }} clientes</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <script>
        (() => {
            const select = document.querySelector('[data-audience]');
            const sync = () => document.querySelectorAll('[data-audience-field]').forEach((field) => {
                field.hidden = field.dataset.audienceField !== select.value;
            });
            select?.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
