@extends('layouts.app')

@section('title', 'Módulo no incluido en tu plan')

@section('content')
    @php
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $paidPlans = $plansWithModule->where('is_free', false)->values();
    @endphp

    <section class="lock-stage {{ !$demoVideo && $demo ? 'has-demo' : '' }}" aria-labelledby="lock-title">
        <div class="lock-aurora" aria-hidden="true"><span></span><span></span><span></span></div>

        @if (!$demoVideo && $demo)
            <div class="lock-demo">
                <p class="lock-demo-label"><i aria-hidden="true"></i>Así funciona {{ $details['label'] }}</p>
                @include('billing.demos.player', ['demo' => $demo])
            </div>
        @elseif ($demoVideo)
            <figure class="lock-video">
                <video src="{{ $demoVideo }}" autoplay muted loop playsinline preload="metadata" aria-label="Demostración del módulo {{ $details['label'] }}"></video>
                <figcaption>Así funciona {{ $details['label'] }}</figcaption>
            </figure>
        @else
        <div class="lock-preview" aria-hidden="true">
            <div class="lock-preview-bar"><i></i><i></i><i></i></div>
            <div class="lock-preview-kpis"><b></b><b></b><b></b></div>
            <svg class="lock-preview-chart" viewBox="0 0 320 90" preserveAspectRatio="none">
                <path d="M0 70 C40 62 60 30 100 38 S160 72 200 44 S270 12 320 20" />
            </svg>
            <div class="lock-preview-rows"><b></b><b></b><b></b></div>
        </div>
        @endif

        <div class="lock-card">
            <div class="lock-emblem" aria-hidden="true">
                <span class="lock-ring"></span>
                <span class="lock-ring lock-ring-late"></span>
                <svg class="lock-icon" viewBox="0 0 48 48">
                    <path class="lock-shackle" d="M15 21v-6a9 9 0 0 1 18 0v6" />
                    <rect class="lock-body" x="10" y="21" width="28" height="21" rx="6" />
                    <circle class="lock-keyhole" cx="24" cy="30.5" r="2.6" />
                    <path class="lock-keyhole" d="M24 33v4" />
                </svg>
                <span class="lock-sparkle lock-sparkle-a">✦</span>
                <span class="lock-sparkle lock-sparkle-b">✦</span>
            </div>

            <span class="lock-eyebrow">Módulo premium</span>
            <h1 id="lock-title">{{ $details['label'] }}</h1>
            <p class="lock-lead">{{ $details['description'] }}</p>
            <p class="lock-note">Tu plan actual no lo incluye. Tus datos están a salvo: al mejorar tu plan se activa en cuanto validemos el pago.</p>

            @if ($paidPlans->isNotEmpty())
                <div class="lock-plans">
                    @foreach ($paidPlans as $plan)
                        <article class="lock-plan" style="--delay: {{ 0.35 + $loop->index * 0.12 }}s">
                            <div>
                                <strong>{{ $plan->name }}</strong>
                                <small>{{ count($plan->moduleKeys()) }} módulos · {{ $plan->max_animals ? number_format($plan->max_animals, 0, ',', '.').' animales' : 'animales ilimitados' }}</small>
                            </div>
                            <span class="lock-plan-price">{{ $money($plan->price_monthly) }}<small>/mes</small></span>
                            @if ($canManageBilling)
                                <a class="lock-cta" href="{{ route('billing.index', ['plan' => $plan->id]) }}#reportar-pago">Mejorar a {{ $plan->name }} <span aria-hidden="true">→</span></a>
                            @endif
                        </article>
                    @endforeach
                </div>
            @endif

            <div class="lock-actions">
                <a class="lock-link" href="{{ route('dashboard') }}">← Volver al inicio</a>
                @if ($canManageBilling)
                    <a class="lock-link" href="{{ route('billing.index') }}">Comparar todos los planes</a>
                @else
                    <span class="lock-hint">Pídele al administrador de tu cuenta que mejore el plan.</span>
                @endif
            </div>
        </div>
    </section>
@endsection
