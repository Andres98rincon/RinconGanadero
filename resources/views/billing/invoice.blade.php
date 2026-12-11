@php
    $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
    $issuerName = $issuer['issuer_name'] ?: config('app.name');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Factura {{ $payment->invoice_number }} · {{ $issuerName }}</title>
    <style>
        :root { color-scheme: light; --ink: #1f2a1f; --muted: #667066; --line: #dfe5dc; --brand: #2f6b3a; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f5f1; color: var(--ink); font: 14px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
        .sheet { max-width: 820px; margin: 24px auto; background: #fff; border: 1px solid var(--line); border-radius: 14px; padding: 40px; }
        header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 3px solid var(--brand); padding-bottom: 20px; }
        h1 { margin: 0 0 4px; font-size: 22px; color: var(--brand); }
        .doc { text-align: right; }
        .doc strong { display: block; font-size: 20px; }
        .muted { color: var(--muted); }
        .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; margin: 24px 0; }
        .parties h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { padding: 10px 8px; border-bottom: 1px solid var(--line); text-align: left; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        td.num, th.num { text-align: right; white-space: nowrap; }
        .totals { margin-left: auto; width: min(320px, 100%); margin-top: 16px; }
        .totals div { display: flex; justify-content: space-between; padding: 6px 0; }
        .totals .grand { border-top: 2px solid var(--ink); font-size: 18px; font-weight: 700; margin-top: 4px; padding-top: 10px; }
        .paid { display: inline-block; margin-top: 8px; padding: 4px 12px; border-radius: 999px; background: #e3f3e6; color: var(--brand); font-weight: 700; }
        footer { margin-top: 32px; padding-top: 16px; border-top: 1px solid var(--line); font-size: 12px; color: var(--muted); }
        .actions { max-width: 820px; margin: 16px auto 0; display: flex; justify-content: flex-end; gap: 8px; }
        .actions button { font: inherit; border: 0; border-radius: 10px; padding: 10px 16px; background: var(--brand); color: #fff; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { border: 0; margin: 0; padding: 0; } .actions { display: none; } }
        @media (max-width: 600px) { .sheet { padding: 20px; margin: 0; border-radius: 0; } header, .parties { display: block; } .doc { text-align: left; margin-top: 12px; } .parties > div + div { margin-top: 16px; } }
    </style>
</head>
<body>
    <div class="actions"><button type="button" onclick="window.print()">Imprimir o guardar PDF</button></div>
    <main class="sheet">
        <header>
            <div>
                <h1>{{ $issuerName }}</h1>
                @if ($issuer['issuer_tax_id'])<div>NIT / C.C. {{ $issuer['issuer_tax_id'] }}</div>@endif
                @if ($issuer['issuer_address'])<div class="muted">{{ $issuer['issuer_address'] }}</div>@endif
                <div class="muted">{{ collect([$issuer['issuer_email'], $issuer['issuer_phone']])->filter()->implode(' · ') }}</div>
            </div>
            <div class="doc">
                <span class="muted">Factura de suscripción</span>
                <strong>{{ $payment->invoice_number }}</strong>
                <div class="muted">Fecha: {{ $payment->reviewed_at?->format('d/m/Y') }}</div>
                <span class="paid">PAGADA</span>
            </div>
        </header>

        <section class="parties">
            <div>
                <h2>Cliente</h2>
                <strong>{{ $payment->tenant->name }}</strong>
                <div class="muted">{{ $payment->tenant->contact_email }}</div>
                @if ($payment->tenant->contact_phone)<div class="muted">{{ $payment->tenant->contact_phone }}</div>@endif
            </div>
            <div>
                <h2>Pago</h2>
                <div>{{ \App\Models\SubscriptionPayment::METHODS[$payment->method] ?? $payment->method }} · Ref. {{ $payment->reference }}</div>
                <div class="muted">Pagado el {{ $payment->paid_on?->format('d/m/Y') }}</div>
            </div>
        </section>

        <table>
            <thead><tr><th>Descripción</th><th>Periodo</th><th class="num">Valor</th></tr></thead>
            <tbody>
                <tr>
                    <td>Suscripción plan {{ $payment->plan->name }} · {{ \App\Models\Plan::CYCLE_LABELS[$payment->billing_cycle] ?? $payment->billing_cycle }}</td>
                    <td>{{ $payment->period_starts_at?->format('d/m/Y') }} – {{ $payment->period_ends_at?->format('d/m/Y') }}</td>
                    <td class="num">{{ $money($payment->base_amount) }}</td>
                </tr>
                @if ((float) $payment->discount_amount > 0)
                    <tr>
                        <td>Descuento{{ $payment->coupon ? ' (cupón '.$payment->coupon->code.')' : '' }}</td>
                        <td></td>
                        <td class="num">− {{ $money($payment->discount_amount) }}</td>
                    </tr>
                @endif
                @if ((float) $payment->credit_amount > 0)
                    <tr>
                        <td>Saldo a favor por cambio de plan (días no usados del plan anterior)</td>
                        <td></td>
                        <td class="num">− {{ $money($payment->credit_amount) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>

        <div class="totals">
            <div><span>Subtotal</span><span>{{ $money($payment->base_amount) }}</span></div>
            <div><span>Descuento</span><span>{{ $money($payment->discount_amount) }}</span></div>
            @if ((float) $payment->credit_amount > 0)<div><span>Saldo a favor</span><span>{{ $money($payment->credit_amount) }}</span></div>@endif
            <div class="grand"><span>Total pagado</span><span>{{ $money($payment->amount) }}</span></div>
        </div>

        <footer>
            @if ($issuer['invoice_footer'])<p>{!! nl2br(e($issuer['invoice_footer'])) !!}</p>@endif
            <p>Documento soporte de pago de la suscripción. No reemplaza la factura electrónica de venta cuando la ley la exija.</p>
        </footer>
    </main>
</body>
</html>
