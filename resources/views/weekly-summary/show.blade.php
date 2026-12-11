@extends('layouts.app')

@section('title', 'Resumen semanal')

@php
    $number = fn (float $value, int $decimals = 1): string => number_format($value, $decimals, ',', '.');
    $milkChange = $summary['milk']['change'];
    $farmQuery = array_filter(['farm_id' => $filters['farm_id'] ?? null]);
@endphp

@section('content')
    <div class="nt-hero ws-hero">
        <div class="nt-hero-text">
            <div class="eyebrow">Resumen semanal</div>
            <h1>{{ $period }}</h1>
            <p class="page-subtitle">{{ implode(', ', $summary['farm_names']) ?: 'Tus fincas' }}</p>
        </div>
        <div class="ws-share">
            <a class="button ws-whatsapp" href="https://wa.me/?text={{ rawurlencode($whatsappText) }}" target="_blank" rel="noopener" data-whatsapp-share>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.1 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.6-.3z"/></svg>
                Enviar a WhatsApp
            </a>
            <button class="button button-secondary" type="button" data-copy-summary="{{ $whatsappText }}">Copiar texto</button>
        </div>
    </div>

    <nav class="ws-nav" aria-label="Semanas">
        <a class="button button-secondary button-small" href="{{ route('weekly-summary.show', ['week' => $previousWeek] + $farmQuery) }}">← Semana anterior</a>
        @if ($farms->count() > 1)
            <form method="GET" action="{{ route('weekly-summary.show') }}">
                <input type="hidden" name="week" value="{{ $summary['start']->toDateString() }}">
                <select class="control" name="farm_id" aria-label="Finca" onchange="this.form.submit()">
                    <option value="">Todas las fincas</option>
                    @foreach ($farms as $farm)
                        <option value="{{ $farm->id }}" @selected(($filters['farm_id'] ?? null) == $farm->id)>{{ $farm->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
        @if ($nextWeek)
            <a class="button button-secondary button-small" href="{{ route('weekly-summary.show', ['week' => $nextWeek] + $farmQuery) }}">Semana siguiente →</a>
        @else
            <span></span>
        @endif
    </nav>

    <section class="ws-grid" aria-label="Cifras de la semana">
        <article class="ws-tile tone-green">
            <span class="ws-emoji" aria-hidden="true">🍼</span>
            <strong>{{ $summary['births']['total'] }}</strong>
            <span>Nacimientos</span>
            @if ($summary['births']['total'] > 0)<small>{{ $summary['births']['females'] }} hembras · {{ $summary['births']['males'] }} machos</small>@endif
        </article>
        @if ($summary['sections']['reproduction'])
        <article class="ws-tile tone-rose">
            <span class="ws-emoji" aria-hidden="true">🐮</span>
            <strong>{{ $summary['calvings'] }}</strong>
            <span>Partos</span>
            <small>{{ $summary['pregnancies'] }} preñeces confirmadas · {{ $summary['services'] }} servicios</small>
        </article>
        @endif
        @if ($summary['sections']['weights'])
        <article class="ws-tile tone-amber">
            <span class="ws-emoji" aria-hidden="true">⚖️</span>
            <strong>{{ $summary['weighings']['count'] }}</strong>
            <span>Pesajes</span>
            @if ($summary['weighings']['average_kg'] !== null)<small>Promedio {{ $number($summary['weighings']['average_kg']) }} kg</small>@endif
        </article>
        @endif
        @if ($summary['sections']['milk'])
        <article class="ws-tile tone-sky">
            <span class="ws-emoji" aria-hidden="true">🥛</span>
            <strong>{{ $number($summary['milk']['total']) }} L</strong>
            <span>Leche</span>
            <small>
                {{ $number($summary['milk']['daily_average']) }} L/día
                @if ($milkChange !== null)
                    · <b @class(['ws-up' => $milkChange >= 0, 'ws-down' => $milkChange < 0])>{{ $milkChange >= 0 ? '▲ +' : '▼ ' }}{{ $number($milkChange) }} %</b> vs. semana anterior
                @endif
            </small>
        </article>
        @endif
    </section>

    @if ($summary['sections']['alerts'])
    <section class="db-card ws-alerts" aria-labelledby="ws-alerts-title">
        <div class="db-card-head">
            <div class="db-card-title"><div><h3 id="ws-alerts-title">Alertas vigentes</h3><p>{{ $summary['alerts']['total'] }} por revisar{{ $summary['alerts']['high'] > 0 ? ', '.$summary['alerts']['high'].' urgentes' : '' }}</p></div></div>
            <a class="db-link" href="{{ route('insights.index', $farmQuery) }}">Ver todas →</a>
        </div>
        @if ($summary['alerts']['top'] === [])
            <p class="ws-ok">✅ Sin alertas: el hato va bien.</p>
        @else
            <ul class="ws-alert-list">
                @foreach ($summary['alerts']['top'] as $title)
                    <li>{{ $title }}</li>
                @endforeach
            </ul>
        @endif
    </section>
    @endif

    <details class="ws-preview">
        <summary>Ver el mensaje que se enviará por WhatsApp</summary>
        <pre>{{ $whatsappText }}</pre>
    </details>

    <script>
        document.querySelector('[data-copy-summary]')?.addEventListener('click', async (event) => {
            const button = event.currentTarget;
            await navigator.clipboard?.writeText(button.dataset.copySummary);
            button.textContent = 'Copiado ✓';
        });
    </script>
@endsection
