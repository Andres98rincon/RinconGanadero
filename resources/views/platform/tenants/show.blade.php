@extends('layouts.app')

@section('title', 'Cliente · '.$tenant->name)

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $stateTones = ['free' => 'tag-muted', 'trial' => 'tag-info', 'active' => 'tag-active', 'grace' => 'tag-warning', 'read_only' => 'tag-danger', 'expired' => 'tag-danger', 'suspended' => 'tag-danger'];
        $paymentTones = ['pending' => 'tag-warning', 'approved' => 'tag-active', 'rejected' => 'tag-danger'];
    @endphp

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('platform.index') }}">Plataforma</a> / Cliente</div>
            <h1>{{ $tenant->name }} <span class="tag {{ $stateTones[$state] ?? 'tag-muted' }}">{{ \App\Models\Tenant::STATE_LABELS[$state] }}</span></h1>
            <p class="page-subtitle">Cliente desde el {{ $tenant->created_at?->format('d/m/Y') }} · {{ $tenant->contact_email ?: 'sin correo' }}{{ $tenant->contact_phone ? ' · '.$tenant->contact_phone : '' }}</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <section class="pl-actions form-panel" aria-label="Acciones rápidas">
        @if ($tenant->status === 'suspended')
            <form method="POST" action="{{ route('platform.tenants.action', $tenant) }}">
                @csrf
                <input type="hidden" name="action" value="activate">
                <button class="button button-primary" type="submit">Reactivar cuenta</button>
            </form>
        @else
            <form method="POST" action="{{ route('platform.tenants.action', $tenant) }}" data-confirm="¿Suspender la cuenta {{ $tenant->name }}? Sus usuarios solo podrán ver su plan, pagar y escribir a soporte.">
                @csrf
                <input type="hidden" name="action" value="suspend">
                <button class="button button-danger" type="submit">Suspender cuenta</button>
            </form>
        @endif
        <form class="pl-inline-form" method="POST" action="{{ route('platform.tenants.action', $tenant) }}">
            @csrf
            <input type="hidden" name="action" value="trial">
            <label for="trial-days">Dar prueba de</label>
            <input class="control" id="trial-days" name="days" type="number" min="1" max="365" value="15" required>
            <span>días del plan</span>
            <select class="control" name="plan_id" aria-label="Plan de la prueba">
                @foreach ($plans->where('is_free', false) as $plan)
                    <option value="{{ $plan->id }}" @selected($tenant->plan_id === $plan->id)>{{ $plan->name }}</option>
                @endforeach
            </select>
            <button class="button button-secondary" type="submit">Dar días</button>
        </form>
        @error('days')<span class="field-error">{{ $message }}</span>@enderror
    </section>

    <section class="pl-usage" aria-label="Uso">
        @foreach ($usage as $item)
            <span><strong>{{ number_format($item['used'], 0, ',', '.') }}</strong> / {{ $item['limit'] ? number_format($item['limit'], 0, ',', '.') : '∞' }} {{ mb_strtolower($item['label']) }}</span>
        @endforeach
    </section>

    <form class="form-layout" method="POST" action="{{ route('platform.tenants.update', $tenant) }}">
        @csrf
        @method('PUT')
        <section class="form-panel">
            <div class="section-heading">
                <h2>Suscripción</h2>
                <p>Cambia el plan, las fechas o los días de gracia. Aprobar un pago actualiza estas fechas automáticamente.</p>
            </div>
            <div class="field-grid">
                <div class="field">
                    <label for="name">Nombre de la cuenta *</label>
                    <input class="control" id="name" name="name" value="{{ old('name', $tenant->name) }}" maxlength="120" required>
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="contact_email">Correo de contacto</label>
                    <input class="control" id="contact_email" name="contact_email" type="email" value="{{ old('contact_email', $tenant->contact_email) }}" maxlength="255">
                    @error('contact_email')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="contact_phone">Teléfono</label>
                    <input class="control" id="contact_phone" name="contact_phone" value="{{ old('contact_phone', $tenant->contact_phone) }}" maxlength="40">
                </div>
                <div class="field">
                    <label for="plan_id">Plan *</label>
                    <select class="control" id="plan_id" name="plan_id" required>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id', $tenant->plan_id) === (string) $plan->id)>{{ $plan->name }}{{ $plan->is_active ? '' : ' (inactivo)' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="status">Estado *</label>
                    <select class="control" id="status" name="status" required>
                        @foreach (\App\Models\Tenant::STATUSES as $status => $label)
                            <option value="{{ $status }}" @selected(old('status', $tenant->status) === $status)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="billing_cycle">Ciclo de cobro *</label>
                    <select class="control" id="billing_cycle" name="billing_cycle" required>
                        @foreach (\App\Models\Plan::CYCLE_LABELS as $cycle => $label)
                            <option value="{{ $cycle }}" @selected(old('billing_cycle', $tenant->billing_cycle ?? 'monthly') === $cycle)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="trial_ends_at">Fin de la prueba</label>
                    <input class="control" id="trial_ends_at" name="trial_ends_at" type="date" value="{{ old('trial_ends_at', $tenant->trial_ends_at?->toDateString()) }}">
                    @error('trial_ends_at')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="current_period_ends_at">Pagado hasta</label>
                    <input class="control" id="current_period_ends_at" name="current_period_ends_at" type="date" value="{{ old('current_period_ends_at', $tenant->current_period_ends_at?->toDateString()) }}">
                    <small class="field-hint">Vacío en un plan de pago = sin vencimiento.</small>
                </div>
                <div class="field">
                    <label for="grace_days">Días de gracia *</label>
                    <input class="control" id="grace_days" name="grace_days" type="number" min="0" max="60" value="{{ old('grace_days', $tenant->grace_days) }}" required>
                </div>
            </div>
            <div class="field">
                <label for="notes">Notas internas</label>
                <textarea class="control" id="notes" name="notes" rows="3" maxlength="2000">{{ old('notes', $tenant->notes) }}</textarea>
            </div>

            <div class="section-heading">
                <h2>Módulos de este cliente</h2>
                <p>"Según plan" usa lo que trae su plan. Puedes regalar un módulo o quitarlo solo a este cliente.</p>
            </div>
            <div class="pl-module-grid">
                @foreach ($modules as $key => $module)
                    @php($current = array_key_exists($key, $overrides) ? ($overrides[$key] ? 'on' : 'off') : 'plan')
                    <label class="pl-module-row">
                        <span><strong>{{ $module['label'] }}</strong><small>{{ $tenant->effectivePlan()?->includesModule($key) ? 'Incluido en su plan' : 'No incluido en su plan' }}</small></span>
                        <select class="control" name="modules[{{ $key }}]">
                            <option value="plan" @selected($current === 'plan')>Según plan</option>
                            <option value="on" @selected($current === 'on')>Activado</option>
                            <option value="off" @selected($current === 'off')>Quitado</option>
                        </select>
                    </label>
                @endforeach
            </div>

            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('platform.index') }}">Volver</a>
                <button class="button button-primary" type="submit">Guardar cambios</button>
            </div>
        </section>
    </form>

    <section class="table-wrap" aria-label="Fincas del cliente">
        <div class="section-heading"><h2>Fincas ({{ $tenant->farms->count() }})</h2></div>
        @if ($tenant->farms->isEmpty())
            <div class="empty-state"><strong>Sin fincas.</strong></div>
        @else
            <table class="data-table">
                <thead><tr><th>Finca</th><th>Código</th><th>Municipio</th><th>Encargado</th><th>Estado</th></tr></thead>
                <tbody>
                    @foreach ($tenant->farms as $farm)
                        <tr>
                            <td><strong>{{ $farm->name }}</strong></td>
                            <td>{{ $farm->code }}</td>
                            <td>{{ collect([$farm->municipality, $farm->province])->filter()->implode(', ') ?: '—' }}</td>
                            <td>{{ $farm->manager_name ?: '—' }}</td>
                            <td>{{ $farm->status === 'active' ? 'Activa' : 'Inactiva' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <section class="table-wrap" aria-label="Usuarios del cliente">
        <div class="section-heading"><h2>Usuarios ({{ $tenant->users->count() }})</h2></div>
        <table class="data-table">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Rol</th><th>Creado</th></tr></thead>
            <tbody>
                @foreach ($tenant->users as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td>{{ $user->email }}</td>
                        <td>{{ $user->roles->pluck('name')->map(fn ($role) => str($role)->replace('-', ' ')->title())->implode(', ') ?: '—' }}</td>
                        <td>{{ $user->created_at?->format('d/m/Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="table-wrap" aria-label="Pagos del cliente">
        <div class="section-heading"><h2>Pagos</h2></div>
        @if ($payments->isEmpty())
            <div class="empty-state"><strong>Sin pagos reportados.</strong></div>
        @else
            <table class="data-table">
                <thead><tr><th>Fecha</th><th>Plan</th><th>Valor</th><th>Estado</th><th>Factura</th></tr></thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td>{{ $payment->paid_on?->format('d/m/Y') }}<small class="animal-sub">{{ \App\Models\SubscriptionPayment::METHODS[$payment->method] ?? $payment->method }} · {{ $payment->reference }}</small></td>
                            <td>{{ $payment->plan?->name }}<small class="animal-sub">{{ \App\Models\Plan::CYCLE_LABELS[$payment->billing_cycle] ?? '' }}{{ $payment->coupon ? ' · '.$payment->coupon->code : '' }}</small></td>
                            <td>{{ $money($payment->amount) }}</td>
                            <td><span class="tag {{ $paymentTones[$payment->status] ?? 'tag-muted' }}">{{ \App\Models\SubscriptionPayment::STATUSES[$payment->status] ?? $payment->status }}</span></td>
                            <td>
                                @if ($payment->invoice_number)
                                    <a href="{{ route('platform.invoices.show', $payment) }}" target="_blank">{{ $payment->invoice_number }}</a>
                                @elseif ($payment->isPending())
                                    <a href="{{ route('platform.payments.index') }}">Revisar</a>
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
