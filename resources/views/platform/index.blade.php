@extends('layouts.app')

@section('title', 'Plataforma · Clientes')

@section('content')
    @php
        $stateTones = ['free' => 'tag-muted', 'trial' => 'tag-info', 'active' => 'tag-active', 'grace' => 'tag-warning', 'expired' => 'tag-danger', 'suspended' => 'tag-danger'];
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
    @endphp

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Tus clientes</h1>
            <p class="page-subtitle">Cuentas registradas, quién paga, quién está por vencer y cuánto factura el negocio.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-secondary" href="{{ route('platform.announcements.create') }}">📣 Enviar aviso</a>
            <a class="button button-primary" href="{{ route('platform.tenants.create') }}"><span aria-hidden="true">+</span> Crear cliente</a>
        </div>
    </div>

    @include('platform.partials.nav')

    <section class="pl-stats" aria-label="Resumen del negocio">
        <article class="pl-stat"><span>Clientes registrados</span><strong>{{ number_format($stats['tenants'], 0, ',', '.') }}</strong></article>
        <article class="pl-stat"><span>Clientes que pagan</span><strong>{{ number_format($stats['paying'], 0, ',', '.') }}</strong></article>
        <article class="pl-stat"><span>Ingreso mensual recurrente</span><strong>{{ $money($stats['monthlyRecurring']) }}</strong></article>
        <article class="pl-stat"><span>Recaudado este mes</span><strong>{{ $money($stats['collectedThisMonth']) }}</strong></article>
        <a class="pl-stat pl-stat-link {{ $stats['pendingPayments'] > 0 ? 'is-alert' : '' }}" href="{{ route('platform.payments.index') }}"><span>Pagos por validar</span><strong>{{ $stats['pendingPayments'] }}</strong></a>
    </section>

    <section class="pl-usage" aria-label="Uso de la plataforma">
        <span><strong>{{ number_format($usageStats['farms'], 0, ',', '.') }}</strong> fincas</span>
        <span><strong>{{ number_format($usageStats['animals'], 0, ',', '.') }}</strong> animales activos</span>
        <span><strong>{{ number_format($usageStats['users'], 0, ',', '.') }}</strong> usuarios</span>
        <span><strong>{{ number_format($usageStats['activeUsers'], 0, ',', '.') }}</strong> entraron en los últimos 30 días</span>
        <span><strong>{{ $usageStats['newThisMonth'] }}</strong> clientes nuevos este mes</span>
        <a href="{{ route('platform.support.index') }}"><strong>{{ $usageStats['openTickets'] }}</strong> PQR pendientes</a>
    </section>

    @if ($expiringSoon->isNotEmpty())
        <section class="form-panel pl-panel" aria-labelledby="expiring-title">
            <h2 id="expiring-title" class="pl-panel-title">Por vencer en los próximos 15 días</h2>
            <ul class="pl-list">
                @foreach ($expiringSoon as $tenant)
                    <li>
                        <a href="{{ route('platform.tenants.show', $tenant) }}"><strong>{{ $tenant->name }}</strong></a>
                        <span>{{ $tenant->plan?->name }} · vence el {{ ($tenant->subscriptionState() === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at)?->format('d/m/Y') }}</span>
                        <span class="tag tag-warning">{{ max(0, $tenant->daysUntilRenewal()) }} días</span>
                        @if ($tenant->contact_phone)
                            <a class="button button-secondary button-small" href="https://wa.me/{{ preg_replace('/\D+/', '', str_starts_with($tenant->contact_phone, '+') ? $tenant->contact_phone : '57'.$tenant->contact_phone) }}" target="_blank" rel="noopener">WhatsApp</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <form class="pl-filters" method="GET" action="{{ route('platform.index') }}">
        <input class="control" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Buscar por nombre o correo" aria-label="Buscar cliente">
        <select class="control" name="estado" aria-label="Estado de la suscripción">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Tenant::STATE_LABELS as $key => $label)
                <option value="{{ $key }}" @selected($filters['estado'] === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="button button-secondary" type="submit">Filtrar</button>
    </form>

    <section class="table-wrap" aria-label="Clientes">
        @if ($tenants->isEmpty())
            <div class="empty-state"><strong>No hay clientes con ese filtro.</strong>Cuando un ganadero cree su cuenta desde la página de registro aparecerá aquí.</div>
        @else
            <table class="data-table">
                <thead><tr><th>Cliente</th><th>Plan</th><th>Estado</th><th>Vence</th><th>Uso</th><th>Registro</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tenants as $tenant)
                        @php($state = $states[$tenant->getKey()])
                        <tr>
                            <td><strong>{{ $tenant->name }}</strong><small class="animal-sub">{{ $tenant->contact_email ?: 'Sin correo' }}{{ $tenant->contact_phone ? ' · '.$tenant->contact_phone : '' }}</small></td>
                            <td>{{ $tenant->plan?->name ?? '—' }}<small class="animal-sub">{{ \App\Models\Plan::CYCLE_LABELS[$tenant->billing_cycle] ?? '' }}</small></td>
                            <td><span class="tag {{ $stateTones[$state] ?? 'tag-muted' }}">{{ \App\Models\Tenant::STATE_LABELS[$state] }}</span></td>
                            <td>{{ ($state === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at)?->format('d/m/Y') ?? 'Sin vencimiento' }}</td>
                            <td><small>{{ $tenant->farms_count }} fincas · {{ $tenant->users_count }} usuarios</small></td>
                            <td>{{ $tenant->created_at?->format('d/m/Y') }}</td>
                            <td><a class="button button-secondary button-small" href="{{ route('platform.tenants.show', $tenant) }}">Gestionar</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="pl-plan-strip" aria-label="Clientes por plan">
        @foreach ($plans as $plan)
            <a class="pl-plan-chip" href="{{ route('platform.plans.edit', $plan) }}">
                <strong>{{ $plan->name }}</strong>
                <span>{{ $plan->is_free ? 'Gratis' : $money($plan->price_monthly).'/mes' }}</span>
                <small>{{ $plan->tenants_count }} {{ $plan->tenants_count === 1 ? 'cliente' : 'clientes' }}</small>
            </a>
        @endforeach
    </section>
@endsection
