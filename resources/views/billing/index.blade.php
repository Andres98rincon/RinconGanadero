@extends('layouts.app')

@section('title', 'Mi plan')

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $stateTones = ['free' => 'tag-muted', 'trial' => 'tag-info', 'active' => 'tag-active', 'grace' => 'tag-warning', 'read_only' => 'tag-danger', 'expired' => 'tag-danger', 'suspended' => 'tag-danger'];
        $paymentTones = ['pending' => 'tag-warning', 'approved' => 'tag-active', 'rejected' => 'tag-danger'];
        $renewal = $state === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at;
        $paidPlans = $plans->where('is_free', false);
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow">{{ $tenant->name }}</div>
            <h1>Mi plan</h1>
            <p class="page-subtitle">Tu plan actual, lo que incluye y cómo pagar para mejorarlo o renovarlo.</p>
        </div>
        @can('support.use')
            <div class="detail-actions">
                <a class="button button-secondary" href="{{ route('support.create', ['tipo' => 'facturacion']) }}">¿Dudas con tu pago?</a>
            </div>
        @endcan
    </div>

    <section class="billing-current form-panel" aria-label="Plan actual">
        <div class="billing-current-main">
            <span class="eyebrow">Plan actual</span>
            <h2>{{ $tenant->plan?->name ?? 'Sin plan' }} <span class="tag {{ $stateTones[$state] ?? 'tag-muted' }}">{{ \App\Models\Tenant::STATE_LABELS[$state] }}</span></h2>
            @if (in_array($state, ['expired', 'suspended'], true))
                <p>Mientras tanto usas el plan <strong>{{ $effectivePlan?->name ?? 'gratuito' }}</strong>. Tus datos se conservan completos.</p>
            @elseif ($renewal)
                @if ($state === 'read_only')
                    <p>Venció el <strong>{{ $renewal->format('d/m/Y') }}</strong>. Tu cuenta está en <strong>solo lectura</strong> hasta el {{ $tenant->readOnlyEndsAt()?->format('d/m/Y') }}: consultas todo, pero no puedes registrar ni cambiar información. Si no renuevas, pasarás al plan gratuito sin perder tus datos.</p>
                @else
                    <p>{{ $state === 'trial' ? 'La prueba termina' : 'Vence' }} el <strong>{{ $renewal->format('d/m/Y') }}</strong>@if ($state === 'grace') · estás en días de gracia, renueva para no perder los módulos de pago @endif.</p>
                @endif
            @elseif ($state === 'active')
                <p>Tu plan no tiene fecha de vencimiento.</p>
            @else
                <p>Usas el plan gratuito. Mejora cuando quieras para activar más módulos.</p>
            @endif
        </div>
        <div class="billing-usage">
            @foreach ($usage as $item)
                @php($percent = $item['limit'] ? min(100, round($item['used'] * 100 / max(1, $item['limit']))) : 0)
                <div class="billing-meter {{ $item['limit'] && $item['used'] >= $item['limit'] ? 'is-full' : '' }}">
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ number_format($item['used'], 0, ',', '.') }} <small>/ {{ $item['limit'] ? number_format($item['limit'], 0, ',', '.') : 'Ilimitado' }}</small></strong>
                    @if ($item['limit'])<i style="--meter: {{ $percent }}%" aria-hidden="true"></i>@endif
                </div>
            @endforeach
        </div>
    </section>

    <section class="billing-plans" aria-label="Planes disponibles">
        @foreach ($plans as $plan)
            <article class="billing-plan {{ $tenant->plan_id === $plan->id ? 'is-current' : '' }}">
                <header>
                    <h3>{{ $plan->name }}</h3>
                    @if ($tenant->plan_id === $plan->id)<span class="tag tag-active">Tu plan</span>@endif
                </header>
                @if ($plan->is_free)
                    <p class="billing-price"><strong>Gratis</strong></p>
                @else
                    <p class="billing-price"><strong>{{ $money($plan->price_monthly) }}</strong> / mes</p>
                    <p class="billing-price-alt">o {{ $money($plan->price_yearly) }} al año @if ($plan->yearlySavingsPercent() > 0)<span class="tag tag-info">ahorras {{ $plan->yearlySavingsPercent() }}%</span>@endif</p>
                @endif
                @if ($plan->description)<p class="billing-plan-description">{{ $plan->description }}</p>@endif
                <ul class="billing-limits">
                    <li>{{ $plan->max_farms ? $plan->max_farms.' '.($plan->max_farms === 1 ? 'finca' : 'fincas') : 'Fincas ilimitadas' }}</li>
                    <li>{{ $plan->max_animals ? number_format($plan->max_animals, 0, ',', '.').' animales' : 'Animales ilimitados' }}</li>
                    <li>{{ $plan->max_users ? $plan->max_users.' usuarios' : 'Usuarios ilimitados' }}</li>
                </ul>
                <ul class="billing-modules">
                    @foreach ($modules as $key => $module)
                        <li class="{{ $plan->includesModule($key) ? 'is-on' : 'is-off' }}">{{ $module['label'] }}</li>
                    @endforeach
                </ul>
                @unless ($plan->is_free)
                    <a class="button {{ $tenant->plan_id === $plan->id ? 'button-secondary' : 'button-primary' }}" href="#reportar-pago" data-pick-plan="{{ $plan->id }}">{{ $tenant->plan_id === $plan->id ? 'Renovar' : 'Elegir '.$plan->name }}</a>
                @endunless
            </article>
        @endforeach
    </section>

    @if ($paidPlans->isNotEmpty())
        <section class="form-panel billing-pay" id="reportar-pago" aria-labelledby="pay-title">
            <div class="section-heading">
                <h2 id="pay-title">Reportar un pago</h2>
                <p>Paga por el medio que prefieras, adjunta el comprobante y activamos tu plan apenas lo validemos.</p>
            </div>

            @if ($paymentInstructions)
                <div class="billing-instructions">{!! nl2br(e($paymentInstructions)) !!}</div>
            @endif

            @if ($hasPendingPayment)
                <div class="role-notice">Ya tienes un pago por validar. Te avisaremos en la campana de notificaciones cuando lo revisemos.</div>
            @else
                <form class="form-layout" method="POST" action="{{ route('billing.payments.store') }}" enctype="multipart/form-data" data-billing-form data-quote-url="{{ route('billing.quote') }}">
                    @csrf
                    <div class="field-grid">
                        <div class="field">
                            <label for="plan_id">Plan *</label>
                            <select class="control" id="plan_id" name="plan_id" required data-quote-input>
                                @foreach ($paidPlans as $plan)
                                    <option value="{{ $plan->id }}" @selected((string) old('plan_id', $preselectedPlanId ?? ($tenant->plan?->is_free ? $paidPlans->first()->id : $tenant->plan_id)) === (string) $plan->id)>{{ $plan->name }}</option>
                                @endforeach
                            </select>
                            @error('plan_id')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="billing_cycle">Periodo *</label>
                            <select class="control" id="billing_cycle" name="billing_cycle" required data-quote-input>
                                @foreach (\App\Models\Plan::CYCLE_LABELS as $cycle => $label)
                                    <option value="{{ $cycle }}" @selected(old('billing_cycle', $tenant->billing_cycle ?? 'monthly') === $cycle)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="coupon_code">Cupón de descuento</label>
                            <input class="control" id="coupon_code" name="coupon_code" value="{{ old('coupon_code') }}" maxlength="40" autocomplete="off" data-quote-input style="text-transform: uppercase">
                            @error('coupon_code')<span class="field-error">{{ $message }}</span>@enderror
                            <small class="field-hint" data-coupon-feedback></small>
                        </div>
                        <div class="field">
                            <label for="method">Medio de pago *</label>
                            <select class="control" id="method" name="method" required>
                                @foreach (\App\Models\SubscriptionPayment::METHODS as $method => $label)
                                    <option value="{{ $method }}" @selected(old('method') === $method)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="reference">Referencia de la transacción *</label>
                            <input class="control" id="reference" name="reference" value="{{ old('reference') }}" maxlength="120" required>
                            @error('reference')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="paid_on">Fecha del pago *</label>
                            <input class="control" id="paid_on" name="paid_on" type="date" value="{{ old('paid_on', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required>
                            @error('paid_on')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="proof">Comprobante (PDF o foto, máx. 10 MB) *</label>
                            <input class="control" id="proof" name="proof" type="file" accept=".pdf,image/jpeg,image/png,image/webp" required>
                            @error('proof')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>

                    <div class="billing-quote" data-quote-box aria-live="polite">
                        <span>Valor <strong data-quote-base>—</strong></span>
                        <span>Descuento <strong data-quote-discount>—</strong></span>
                        <span data-quote-credit-row hidden title="Valor de los días que ya pagaste en tu plan actual y no alcanzarás a usar">Saldo a favor <strong data-quote-credit>—</strong></span>
                        <span class="billing-quote-total">Total a pagar <strong data-quote-amount>—</strong></span>
                    </div>

                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Enviar comprobante</button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    <section class="table-wrap" aria-label="Historial de pagos">
        <div class="section-heading"><h2>Pagos y facturas</h2></div>
        @if ($payments->isEmpty())
            <div class="empty-state"><strong>Aún no has reportado pagos.</strong>Cuando reportes uno, aquí verás su estado y podrás descargar la factura.</div>
        @else
            <table class="data-table">
                <thead><tr><th>Fecha</th><th>Plan</th><th>Valor</th><th>Estado</th><th>Periodo</th><th></th></tr></thead>
                <tbody>
                    @foreach ($payments as $payment)
                        <tr>
                            <td>{{ $payment->paid_on?->format('d/m/Y') }}<small class="animal-sub">{{ \App\Models\SubscriptionPayment::METHODS[$payment->method] ?? $payment->method }} · {{ $payment->reference }}</small></td>
                            <td>{{ $payment->plan?->name }}<small class="animal-sub">{{ \App\Models\Plan::CYCLE_LABELS[$payment->billing_cycle] ?? '' }}{{ $payment->coupon ? ' · cupón '.$payment->coupon->code : '' }}</small></td>
                            <td>{{ $money($payment->amount) }}@if ((float) $payment->discount_amount > 0)<small class="animal-sub">Descuento {{ $money($payment->discount_amount) }}</small>@endif</td>
                            <td>
                                <span class="tag {{ $paymentTones[$payment->status] ?? 'tag-muted' }}">{{ \App\Models\SubscriptionPayment::STATUSES[$payment->status] ?? $payment->status }}</span>
                                @if ($payment->status === 'rejected' && $payment->review_notes)<small class="animal-sub">{{ $payment->review_notes }}</small>@endif
                            </td>
                            <td>{{ $payment->period_ends_at ? $payment->period_starts_at?->format('d/m/Y').' – '.$payment->period_ends_at->format('d/m/Y') : '—' }}</td>
                            <td>
                                <div class="detail-actions">
                                    @if ($payment->invoice_number)
                                        <a class="button button-secondary button-small" href="{{ route('billing.invoices.show', $payment) }}" target="_blank">Factura {{ $payment->invoice_number }}</a>
                                    @endif
                                    @if ($payment->hasMedia('proof'))
                                        <a class="button button-secondary button-small" href="{{ route('billing.payments.proof', $payment) }}">Comprobante</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    <script>
        (() => {
            const form = document.querySelector('[data-billing-form]');
            if (!form) return;
            const money = (value) => '$' + Math.round(Number(value)).toLocaleString('es-CO');
            const feedback = form.querySelector('[data-coupon-feedback]');
            let timer;
            const refresh = async () => {
                const body = new FormData();
                ['plan_id', 'billing_cycle', 'coupon_code'].forEach((name) => body.append(name, form.elements[name].value));
                body.append('_token', form.elements._token.value);
                try {
                    const response = await fetch(form.dataset.quoteUrl, { method: 'POST', body, headers: { Accept: 'application/json' } });
                    if (!response.ok) return;
                    const quote = await response.json();
                    form.querySelector('[data-quote-base]').textContent = money(quote.base);
                    form.querySelector('[data-quote-discount]').textContent = quote.discount > 0 ? '− ' + money(quote.discount) : '—';
                    form.querySelector('[data-quote-credit]').textContent = '− ' + money(quote.credit);
                    form.querySelector('[data-quote-credit-row]').hidden = !(quote.credit > 0);
                    form.querySelector('[data-quote-amount]').textContent = money(quote.amount);
                    feedback.textContent = quote.coupon_error ?? quote.coupon_summary ?? '';
                    feedback.classList.toggle('is-error', Boolean(quote.coupon_error));
                } catch (error) {
                    // Sin conexión: el valor final se calcula igual en el servidor al enviar.
                }
            };
            form.querySelectorAll('[data-quote-input]').forEach((input) => input.addEventListener('input', () => {
                clearTimeout(timer);
                timer = setTimeout(refresh, 350);
            }));
            document.querySelectorAll('[data-pick-plan]').forEach((link) => link.addEventListener('click', () => {
                form.elements.plan_id.value = link.dataset.pickPlan;
                refresh();
            }));
            refresh();
        })();
    </script>
@endsection
