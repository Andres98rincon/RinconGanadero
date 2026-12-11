@extends('layouts.app')

@section('title', 'Plataforma · Clientes')
@section('body_class', 'page-dashboard')

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $number = fn ($value) => number_format((float) $value, 0, ',', '.');
        $stateBadges = ['free' => '', 'trial' => 'is-info', 'active' => 'is-success', 'grace' => 'is-warning', 'read_only' => 'is-danger', 'expired' => 'is-danger', 'suspended' => 'is-danger'];
        $stateTones = ['free' => 'teal', 'trial' => 'blue', 'active' => 'green', 'grace' => 'amber', 'read_only' => 'rose', 'expired' => 'rose', 'suspended' => 'rose'];
        $initials = fn (string $name) => \Illuminate\Support\Str::of($name)->squish()->explode(' ')->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
        $maxPlanTenants = max(1, (int) $plans->max('tenants_count'));
        $attention = $stats['pendingPayments'] + $usageStats['openTickets'] + $expiringSoon->count();
    @endphp

    <div class="db">
        <section class="db-band" aria-labelledby="platform-title">
            <span class="db-band-glow db-band-glow-a" aria-hidden="true"></span>
            <span class="db-band-glow db-band-glow-b" aria-hidden="true"></span>
            <svg class="db-band-contours" viewBox="0 0 600 300" preserveAspectRatio="none" aria-hidden="true"><path d="M0 230c90-40 170-30 250 0s170 40 350-30"/><path d="M0 260c110-40 190-25 270 5s170 35 330-25"/><path d="M0 200c80-45 160-40 240-10s180 45 360-35"/><path d="M0 170c70-45 150-45 230-18s190 50 370-38"/></svg>

            <div class="db-band-inner">
                <div class="db-band-main">
                    <div class="db-band-meta">
                        <span class="db-hero-kicker"><span class="db-live-dot"></span> Panel del negocio</span>
                        <span class="db-date">{{ ucfirst(now('America/Bogota')->locale('es')->translatedFormat('l, d \d\e F')) }}</span>
                    </div>
                    <h1 id="platform-title">Tus <em>clientes</em></h1>
                    <p class="db-band-lead">Cuentas registradas, quién paga, quién está por vencer y cuánto factura el negocio.</p>

                    <dl class="db-hero-metrics">
                        <div>
                            <dt><span class="db-hero-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>Clientes</dt>
                            <dd><span data-count="{{ $stats['tenants'] }}">{{ $number($stats['tenants']) }}</span></dd>
                        </div>
                        <div>
                            <dt><span class="db-hero-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg></span>Pagan</dt>
                            <dd><span data-count="{{ $stats['paying'] }}">{{ $number($stats['paying']) }}</span></dd>
                        </div>
                        <div>
                            <dt><span class="db-hero-metric-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></span>Ingreso / mes</dt>
                            <dd>$<span data-count="{{ round($stats['monthlyRecurring']) }}">{{ number_format($stats['monthlyRecurring'], 0, ',', '.') }}</span></dd>
                        </div>
                    </dl>

                    <div class="db-hero-actions">
                        <a class="db-btn db-btn-light" href="{{ route('platform.tenants.create') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg> Crear cliente
                        </a>
                        <a class="db-btn db-btn-ghost" href="{{ route('platform.announcements.create') }}">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Z"/><path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13"/></svg> Enviar aviso
                        </a>
                    </div>
                </div>

                <aside class="db-band-side pl-attention" aria-labelledby="attention-title">
                    <div class="pl-attention-head">
                        <h2 id="attention-title">Requiere tu atención</h2>
                        <span class="pl-attention-total {{ $attention > 0 ? 'is-alert' : '' }}">{{ $attention }}</span>
                    </div>
                    <a class="pl-attention-item" href="{{ route('platform.payments.index') }}">
                        <span class="pl-attention-icon db-tone-amber" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/></svg></span>
                        <span><strong>Pagos por validar</strong><small>Revisa el comprobante y aprueba</small></span>
                        <b class="{{ $stats['pendingPayments'] > 0 ? 'is-alert' : '' }}">{{ $stats['pendingPayments'] }}</b>
                    </a>
                    <a class="pl-attention-item" href="{{ route('platform.support.index') }}">
                        <span class="pl-attention-icon db-tone-blue" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12Z"/></svg></span>
                        <span><strong>PQR sin responder</strong><small>Peticiones, quejas y reclamos</small></span>
                        <b class="{{ $usageStats['openTickets'] > 0 ? 'is-alert' : '' }}">{{ $usageStats['openTickets'] }}</b>
                    </a>
                    <a class="pl-attention-item" href="#por-vencer">
                        <span class="pl-attention-icon db-tone-rose" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/></svg></span>
                        <span><strong>Por vencer en 15 días</strong><small>Recuérdales renovar a tiempo</small></span>
                        <b class="{{ $expiringSoon->isNotEmpty() ? 'is-alert' : '' }}">{{ $expiringSoon->count() }}</b>
                    </a>
                </aside>
            </div>
        </section>

        <div class="db-body">
            @include('platform.partials.nav')

            <section class="db-kpis" aria-label="Indicadores del negocio">
                <a class="db-kpi db-tone-green" href="{{ route('platform.index', ['estado' => 'active']) }}">
                    <div class="db-kpi-top">
                        <span class="db-kpi-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg></span>
                        <span class="db-pill {{ $usageStats['newThisMonth'] > 0 ? 'is-up' : '' }}">+{{ $usageStats['newThisMonth'] }} este mes</span>
                    </div>
                    <strong class="db-kpi-value"><span data-count="{{ $stats['tenants'] }}">{{ $number($stats['tenants']) }}</span></strong>
                    <span class="db-kpi-label">Clientes registrados</span>
                    <span class="db-kpi-foot">{{ $stateCounts['trial'] ?? 0 }} en prueba · {{ $stateCounts['free'] ?? 0 }} en plan gratis</span>
                </a>
                <a class="db-kpi db-tone-blue" href="{{ route('platform.reports.index') }}">
                    <div class="db-kpi-top">
                        <span class="db-kpi-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg></span>
                        <span class="db-pill">Recurrente</span>
                    </div>
                    <strong class="db-kpi-value">$<span data-count="{{ round($stats['monthlyRecurring']) }}">{{ number_format($stats['monthlyRecurring'], 0, ',', '.') }}</span></strong>
                    <span class="db-kpi-label">Ingreso mensual</span>
                    <span class="db-kpi-foot">{{ $stats['paying'] }} {{ $stats['paying'] === 1 ? 'cliente paga' : 'clientes pagan' }} su plan</span>
                </a>
                <a class="db-kpi db-tone-violet" href="{{ route('platform.reports.index') }}">
                    <div class="db-kpi-top">
                        <span class="db-kpi-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg></span>
                        <span class="db-pill">{{ ucfirst(now()->locale('es')->translatedFormat('F')) }}</span>
                    </div>
                    <strong class="db-kpi-value">$<span data-count="{{ round($stats['collectedThisMonth']) }}">{{ number_format($stats['collectedThisMonth'], 0, ',', '.') }}</span></strong>
                    <span class="db-kpi-label">Recaudado este mes</span>
                    <span class="db-kpi-foot">Pagos aprobados desde el día 1</span>
                </a>
                <a class="db-kpi db-tone-amber" href="{{ route('platform.payments.index') }}">
                    <div class="db-kpi-top">
                        <span class="db-kpi-icon"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg></span>
                        <span class="db-pill {{ $stats['pendingPayments'] > 0 ? 'is-down' : 'is-up' }}">{{ $stats['pendingPayments'] > 0 ? 'Pendiente' : 'Al día' }}</span>
                    </div>
                    <strong class="db-kpi-value"><span data-count="{{ $stats['pendingPayments'] }}">{{ $stats['pendingPayments'] }}</span></strong>
                    <span class="db-kpi-label">Pagos por validar</span>
                    <span class="db-kpi-foot">{{ ($stateCounts['grace'] ?? 0) + ($stateCounts['read_only'] ?? 0) + ($stateCounts['expired'] ?? 0) }} cuentas vencidas o en gracia</span>
                </a>
            </section>

            <div class="db-grid db-grid-charts">
                <section class="db-card" id="por-vencer" aria-labelledby="expiring-title">
                    <div class="db-card-head">
                        <div class="db-card-title">
                            <span class="db-card-icon db-tone-rose"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2.5M9 2h6"/></svg></span>
                            <div><h3 id="expiring-title">Por vencer</h3><p>Planes y pruebas que terminan en los próximos 15 días</p></div>
                        </div>
                        <a class="db-link" href="{{ route('platform.index', ['estado' => 'grace']) }}">En gracia →</a>
                    </div>
                    @if ($expiringSoon->isEmpty())
                        <div class="db-empty"><span aria-hidden="true">🎉</span>Ningún cliente vence en los próximos 15 días.</div>
                    @else
                        <ul class="db-list">
                            @foreach ($expiringSoon as $tenant)
                                @php
                                    $tenantState = $tenant->subscriptionState();
                                    $endsAt = $tenantState === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at;
                                    $daysLeft = max(0, (int) $tenant->daysUntilRenewal());
                                @endphp
                                <li class="db-row">
                                    <span class="db-date-chip"><strong>{{ $daysLeft }}</strong><small>{{ $daysLeft === 1 ? 'día' : 'días' }}</small></span>
                                    <a class="db-row-main" href="{{ route('platform.tenants.show', $tenant) }}">
                                        <strong>{{ $tenant->name }}</strong>
                                        <small>{{ $tenant->plan?->name }} · {{ $tenantState === 'trial' ? 'la prueba termina' : 'vence' }} el {{ $endsAt?->format('d/m/Y') }}</small>
                                    </a>
                                    <span class="db-badge {{ $stateBadges[$tenantState] ?? '' }}">{{ \App\Models\Tenant::STATE_LABELS[$tenantState] }}</span>
                                    @if ($tenant->contact_phone)
                                        <a class="pl-whatsapp" href="https://wa.me/{{ preg_replace('/\D+/', '', str_starts_with($tenant->contact_phone, '+') ? $tenant->contact_phone : '57'.$tenant->contact_phone) }}?text={{ rawurlencode('Hola, te escribimos de '.config('app.name').': tu plan '.$tenant->plan?->name.' vence el '.$endsAt?->format('d/m/Y').'. ¿Te ayudamos a renovarlo?') }}" target="_blank" rel="noopener" title="Escribir por WhatsApp" aria-label="Escribir por WhatsApp a {{ $tenant->name }}">
                                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 3.5A11 11 0 0 0 3.6 17.2L2 22l4.9-1.5A11 11 0 0 0 20.5 3.5Z"/><path d="M8.5 8.5c0 4 3 7 7 7l1.5-1.5-2-1-1 1c-1.5-.5-2.5-1.5-3-3l1-1-1-2Z"/></svg>
                                        </a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>

                <section class="db-card" aria-labelledby="plans-title">
                    <div class="db-card-head">
                        <div class="db-card-title">
                            <span class="db-card-icon db-tone-violet"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 2 9 5-9 5-9-5 9-5Z"/><path d="m3 12 9 5 9-5M3 17l9 5 9-5"/></svg></span>
                            <div><h3 id="plans-title">Clientes por plan</h3><p>Precio mensual y cuántas cuentas lo usan</p></div>
                        </div>
                        <a class="db-link" href="{{ route('platform.plans.index') }}">Planes →</a>
                    </div>
                    <div class="db-species">
                        @foreach ($plans as $plan)
                            <a class="pl-plan-row" href="{{ route('platform.plans.edit', $plan) }}">
                                <div class="db-species-info">
                                    <span class="db-dot db-series-{{ $loop->index % 5 }}"></span>
                                    <span class="db-species-name">{{ $plan->name }} <small class="pl-plan-price">{{ $plan->is_free ? 'Gratis' : $money($plan->price_monthly).'/mes' }}</small></span>
                                    <strong>{{ $plan->tenants_count }}</strong>
                                </div>
                                <span class="db-track"><span class="db-progress db-series-{{ $loop->index % 5 }}" style="--w: {{ round($plan->tenants_count * 100 / $maxPlanTenants) }}%"></span></span>
                            </a>
                        @endforeach
                    </div>
                    <div class="db-sex-split pl-usage-split">
                        <div><strong>{{ $number($usageStats['farms']) }}</strong><small>Fincas</small></div>
                        <div><strong>{{ $number($usageStats['animals']) }}</strong><small>Animales</small></div>
                        <div><strong>{{ $number($usageStats['users']) }}</strong><small>Usuarios</small></div>
                        <div><strong>{{ $number($usageStats['activeUsers']) }}</strong><small>Activos 30 días</small></div>
                    </div>
                </section>
            </div>

            <section class="db-card" aria-labelledby="clients-title">
                <div class="db-card-head pl-clients-head">
                    <div class="db-card-title">
                        <span class="db-card-icon db-tone-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6"/></svg></span>
                        <div><h3 id="clients-title">Todas las cuentas</h3><p>{{ $tenants->count() }} {{ $tenants->count() === 1 ? 'cliente' : 'clientes' }}{{ $filters['q'] !== '' || $filters['estado'] !== '' ? ' con este filtro' : '' }}</p></div>
                    </div>
                    <form class="pl-search" method="GET" action="{{ route('platform.index') }}" role="search">
                        <label class="pl-search-field">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                            <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Buscar cliente o correo" aria-label="Buscar cliente por nombre o correo">
                        </label>
                        @if ($filters['estado'] !== '')<input type="hidden" name="estado" value="{{ $filters['estado'] }}">@endif
                        <button class="db-link" type="submit">Buscar</button>
                    </form>
                </div>

                <nav class="pl-state-chips" aria-label="Filtrar por estado">
                    <a class="pl-state-chip {{ $filters['estado'] === '' ? 'is-active' : '' }}" href="{{ route('platform.index', array_filter(['q' => $filters['q']])) }}">Todos <span>{{ $stats['tenants'] }}</span></a>
                    @foreach (\App\Models\Tenant::STATE_LABELS as $key => $label)
                        <a class="pl-state-chip db-tone-{{ $stateTones[$key] }} {{ $filters['estado'] === $key ? 'is-active' : '' }}" href="{{ route('platform.index', array_filter(['q' => $filters['q'], 'estado' => $key])) }}">
                            <i aria-hidden="true"></i>{{ $label }} <span>{{ $stateCounts[$key] ?? 0 }}</span>
                        </a>
                    @endforeach
                </nav>

                @if ($tenants->isEmpty())
                    <div class="db-empty"><span aria-hidden="true">🔎</span>No hay clientes con ese filtro. Cuando un ganadero cree su cuenta aparecerá aquí.</div>
                @else
                    <ul class="pl-clients">
                        @foreach ($tenants as $tenant)
                            @php
                                $tenantState = $states[$tenant->getKey()];
                                $endsAt = $tenantState === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at;
                            @endphp
                            <li class="pl-client db-tone-{{ $stateTones[$tenantState] }}">
                                <a class="pl-client-link" href="{{ route('platform.tenants.show', $tenant) }}" aria-label="Gestionar {{ $tenant->name }}"></a>
                                <span class="db-avatar pl-client-avatar" aria-hidden="true">{{ $initials($tenant->name) ?: '?' }}</span>
                                <div class="pl-client-main">
                                    <strong>{{ $tenant->name }}</strong>
                                    @if ($tenant->owner_email_unverified)
                                        <span class="db-badge is-warning pl-unverified" title="El cliente aún no abre el enlace del correo de confirmación">Correo sin verificar</span>
                                    @endif
                                    <small>{{ $tenant->contact_email ?: 'Sin correo' }}{{ $tenant->contact_phone ? ' · '.$tenant->contact_phone : '' }}</small>
                                </div>
                                <div class="pl-client-plan">
                                    <strong>{{ $tenant->plan?->name ?? '—' }}</strong>
                                    <small>{{ $tenant->plan?->is_free ? 'Gratis' : (\App\Models\Plan::CYCLE_LABELS[$tenant->billing_cycle] ?? '') }}</small>
                                </div>
                                <div class="pl-client-meta">
                                    <span title="Fincas"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 21h18M5 21V10l7-5 7 5v11"/></svg>{{ $tenant->farms_count }}</span>
                                    <span title="Usuarios"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>{{ $tenant->users_count }}</span>
                                </div>
                                <div class="pl-client-due">
                                    <small>{{ $tenantState === 'trial' ? 'Prueba hasta' : 'Vence' }}</small>
                                    <strong>{{ $endsAt?->format('d/m/Y') ?? 'Sin vencimiento' }}</strong>
                                </div>
                                <span class="db-badge {{ $stateBadges[$tenantState] ?? '' }}">{{ \App\Models\Tenant::STATE_LABELS[$tenantState] }}</span>
                                <span class="pl-client-go" aria-hidden="true">→</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        </div>
    </div>
@endsection
