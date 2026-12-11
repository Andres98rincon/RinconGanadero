@extends('layouts.app')

@section('title', 'Módulo no incluido en tu plan')

@section('content')
    <section class="billing-locked form-panel">
        <span class="billing-locked-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        </span>
        <span class="eyebrow">Módulo de pago</span>
        <h1>{{ $details['label'] }}</h1>
        <p>Tu plan actual no incluye este módulo. Tus datos están seguros; al mejorar tu plan lo activas de inmediato después de validar el pago.</p>

        @if ($plansWithModule->isNotEmpty())
            <p class="billing-locked-plans">Disponible en:
                @foreach ($plansWithModule as $plan)
                    <span class="tag tag-info">{{ $plan->name }}{{ $plan->is_free ? '' : ' · $'.number_format((float) $plan->price_monthly, 0, ',', '.').'/mes' }}</span>
                @endforeach
            </p>
        @endif

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('dashboard') }}">Volver al inicio</a>
            @if ($canManageBilling)
                <a class="button button-primary" href="{{ route('billing.index') }}">Ver planes</a>
            @else
                <span class="field-hint">Pídele al administrador de tu cuenta que mejore el plan.</span>
            @endif
        </div>
    </section>
@endsection
