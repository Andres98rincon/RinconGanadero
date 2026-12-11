@extends('layouts.app')

@section('title', 'Plataforma · Pagos')

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $paymentTones = ['pending' => 'tag-warning', 'approved' => 'tag-active', 'rejected' => 'tag-danger'];
        $filters = ['pending' => 'Por validar', 'approved' => 'Aprobados', 'rejected' => 'Rechazados', 'all' => 'Todos'];
    @endphp

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Pagos de clientes</h1>
            <p class="page-subtitle">Revisa el comprobante contra tu cuenta de Nequi, Daviplata o banco antes de aprobar. Al aprobar se activa el plan y se genera la factura.</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <nav class="pl-filter-chips" aria-label="Filtrar pagos">
        @foreach ($filters as $key => $label)
            <a class="pl-chip {{ $status === $key ? 'is-active' : '' }}" href="{{ route('platform.payments.index', ['estado' => $key]) }}">{{ $label }}@if ($key !== 'all') <span>{{ $counts[$key] ?? 0 }}</span>@endif</a>
        @endforeach
    </nav>

    <section class="pl-payments" aria-label="Pagos">
        @forelse ($payments as $payment)
            <article class="form-panel pl-payment">
                <header>
                    <div>
                        <a href="{{ route('platform.tenants.show', $payment->tenant) }}"><strong>{{ $payment->tenant?->name }}</strong></a>
                        <small class="animal-sub">Reportado por {{ $payment->submitter?->name ?? '—' }} el {{ $payment->created_at?->format('d/m/Y H:i') }}</small>
                    </div>
                    <span class="tag {{ $paymentTones[$payment->status] ?? 'tag-muted' }}">{{ \App\Models\SubscriptionPayment::STATUSES[$payment->status] ?? $payment->status }}</span>
                </header>
                <dl class="pl-payment-facts">
                    <div><dt>Plan</dt><dd>{{ $payment->plan?->name }} · {{ \App\Models\Plan::CYCLE_LABELS[$payment->billing_cycle] ?? $payment->billing_cycle }}</dd></div>
                    <div><dt>Valor</dt><dd><strong>{{ $money($payment->amount) }}</strong>@if ((float) $payment->discount_amount > 0) <small>(base {{ $money($payment->base_amount) }}, cupón {{ $payment->coupon?->code }} −{{ $money($payment->discount_amount) }})</small>@endif @if ((float) $payment->credit_amount > 0) <small>(saldo a favor por cambio de plan −{{ $money($payment->credit_amount) }})</small>@endif</dd></div>
                    <div><dt>Medio</dt><dd>{{ \App\Models\SubscriptionPayment::METHODS[$payment->method] ?? $payment->method }}</dd></div>
                    <div><dt>Referencia</dt><dd>{{ $payment->reference }}</dd></div>
                    <div><dt>Fecha del pago</dt><dd>{{ $payment->paid_on?->format('d/m/Y') }}</dd></div>
                    @if ($payment->reviewed_at)
                        <div><dt>Revisado</dt><dd>{{ $payment->reviewer?->name }} · {{ $payment->reviewed_at->format('d/m/Y H:i') }}</dd></div>
                    @endif
                    @if ($payment->period_ends_at)
                        <div><dt>Periodo</dt><dd>{{ $payment->period_starts_at?->format('d/m/Y') }} – {{ $payment->period_ends_at->format('d/m/Y') }}</dd></div>
                    @endif
                    @if ($payment->review_notes)
                        <div><dt>Nota</dt><dd>{{ $payment->review_notes }}</dd></div>
                    @endif
                </dl>
                <div class="detail-actions">
                    @if ($payment->hasMedia('proof'))
                        <a class="button button-secondary button-small" href="{{ route('platform.payments.proof', $payment) }}">Ver comprobante</a>
                    @endif
                    @if ($payment->invoice_number)
                        <a class="button button-secondary button-small" href="{{ route('platform.invoices.show', $payment) }}" target="_blank">Factura {{ $payment->invoice_number }}</a>
                    @endif
                </div>
                @if ($payment->isPending())
                    <div class="pl-review">
                        <form method="POST" action="{{ route('platform.payments.approve', $payment) }}" data-confirm="¿Aprobar el pago de {{ $payment->tenant?->name }} por {{ $money($payment->amount) }}? Se activará el plan {{ $payment->plan?->name }}.">
                            @csrf
                            <input class="control" name="review_notes" maxlength="500" placeholder="Nota (opcional)" aria-label="Nota de aprobación">
                            <button class="button button-primary" type="submit">Aprobar</button>
                        </form>
                        <form method="POST" action="{{ route('platform.payments.reject', $payment) }}">
                            @csrf
                            <input class="control" name="review_notes" maxlength="500" placeholder="Motivo del rechazo (lo verá el cliente)" aria-label="Motivo del rechazo" required>
                            <button class="button button-danger" type="submit">Rechazar</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="empty-state"><strong>No hay pagos en esta lista.</strong>Cuando un cliente reporte un pago aparecerá aquí.</div>
        @endforelse
    </section>
    @error('review_notes')<span class="field-error">{{ $message }}</span>@enderror

    {{ $payments->links() }}
@endsection
