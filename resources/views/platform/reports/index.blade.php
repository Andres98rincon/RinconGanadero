@extends('layouts.app')

@section('title', 'Plataforma · Reportes y facturas')

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $maxRevenue = max(1, (float) $months->max('revenue'));
    @endphp

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Reportes y facturas</h1>
            <p class="page-subtitle">Ingresos aprobados, clientes nuevos, distribución por plan y todas las facturas emitidas.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-secondary" href="{{ route('platform.reports.export', $filters) }}">Exportar facturas (Excel)</a>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="pl-filters" method="GET" action="{{ route('platform.reports.index') }}">
        <label>Desde <input class="control" type="date" name="desde" value="{{ $filters['desde'] }}"></label>
        <label>Hasta <input class="control" type="date" name="hasta" value="{{ $filters['hasta'] }}"></label>
        <button class="button button-secondary" type="submit">Ver periodo</button>
    </form>

    <section class="pl-stats" aria-label="Totales del periodo">
        <article class="pl-stat"><span>Ingresos</span><strong>{{ $money($totals['revenue']) }}</strong></article>
        <article class="pl-stat"><span>Pagos aprobados</span><strong>{{ $totals['payments'] }}</strong></article>
        <article class="pl-stat"><span>Pago promedio</span><strong>{{ $money($totals['average']) }}</strong></article>
        <article class="pl-stat"><span>Descuentos dados</span><strong>{{ $money($totals['discounts']) }}</strong></article>
    </section>

    <section class="form-panel pl-panel" aria-labelledby="monthly-title">
        <h2 id="monthly-title" class="pl-panel-title">Ingresos y registros por mes</h2>
        <div class="pl-bars" role="table" aria-label="Ingresos por mes">
            @foreach ($months as $row)
                <div class="pl-bar-row" role="row">
                    <span role="rowheader">{{ $row['label'] }}</span>
                    <span class="pl-bar" role="cell"><i style="width: {{ round($row['revenue'] * 100 / $maxRevenue, 1) }}%"></i></span>
                    <strong role="cell">{{ $money($row['revenue']) }}</strong>
                    <small role="cell">{{ $row['payments'] }} pagos · {{ $row['signups'] }} registros</small>
                </div>
            @endforeach
        </div>
    </section>

    <div class="pl-columns">
        <section class="form-panel pl-panel">
            <h2 class="pl-panel-title">Por plan</h2>
            <ul class="pl-list">
                @forelse ($byPlan as $plan => $row)
                    <li><strong>{{ $plan }}</strong><span>{{ $row['count'] }} pagos</span><span>{{ $money($row['revenue']) }}</span></li>
                @empty
                    <li>Sin pagos en el periodo.</li>
                @endforelse
            </ul>
        </section>
        <section class="form-panel pl-panel">
            <h2 class="pl-panel-title">Por medio de pago</h2>
            <ul class="pl-list">
                @forelse ($byMethod as $method => $row)
                    <li><strong>{{ \App\Models\SubscriptionPayment::METHODS[$method] ?? $method }}</strong><span>{{ $row['count'] }} pagos</span><span>{{ $money($row['revenue']) }}</span></li>
                @empty
                    <li>Sin pagos en el periodo.</li>
                @endforelse
            </ul>
        </section>
        <section class="form-panel pl-panel">
            <h2 class="pl-panel-title">Clientes por estado (hoy)</h2>
            <ul class="pl-list">
                @foreach (\App\Models\Tenant::STATE_LABELS as $state => $label)
                    <li><a href="{{ route('platform.index', ['estado' => $state]) }}"><strong>{{ $label }}</strong></a><span>{{ $byState[$state] ?? 0 }}</span></li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="table-wrap" aria-label="Facturas del periodo">
        <div class="section-heading"><h2>Facturas del periodo</h2></div>
        @if ($invoices->isEmpty())
            <div class="empty-state"><strong>No hay facturas en este periodo.</strong></div>
        @else
            <table class="data-table">
                <thead><tr><th>Factura</th><th>Fecha</th><th>Cliente</th><th>Plan</th><th>Periodo</th><th>Total</th></tr></thead>
                <tbody>
                    @foreach ($invoices as $payment)
                        <tr>
                            <td><a href="{{ route('platform.invoices.show', $payment) }}" target="_blank"><strong>{{ $payment->invoice_number }}</strong></a></td>
                            <td>{{ $payment->reviewed_at?->format('d/m/Y') }}</td>
                            <td><a href="{{ route('platform.tenants.show', $payment->tenant) }}">{{ $payment->tenant?->name }}</a></td>
                            <td>{{ $payment->plan?->name }}<small class="animal-sub">{{ \App\Models\Plan::CYCLE_LABELS[$payment->billing_cycle] ?? '' }}</small></td>
                            <td>{{ $payment->period_starts_at?->format('d/m/Y') }} – {{ $payment->period_ends_at?->format('d/m/Y') }}</td>
                            <td>{{ $money($payment->amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
