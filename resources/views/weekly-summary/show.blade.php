@extends('layouts.app')

@section('title', 'Resumen semanal')

@php
    $number = fn (float $value, int $decimals = 1): string => number_format($value, $decimals, ',', '.');
    $milkChange = $summary['milk']['change'];
    $farmQuery = array_filter(['farm_id' => $filters['farm_id'] ?? null]);
@endphp

@section('content')
    <div class="page-head ws-hero">
        <div>
            <div class="eyebrow">Resumen semanal</div>
            <h1>{{ $period }}</h1>
            <p class="page-subtitle">{{ implode(', ', $summary['farm_names']) ?: 'Tus fincas' }}</p>
        </div>
        <div class="page-actions ws-share">
            <a class="button ws-whatsapp" href="https://wa.me/?text={{ rawurlencode($whatsappText) }}" target="_blank" rel="noopener" data-whatsapp-share>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.1 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.7 11.8 11.8 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.6-.3z"/></svg>
                Enviar a WhatsApp
            </a>
            <button class="button button-secondary" type="button" data-copy-summary="{{ $whatsappText }}">Copiar texto</button>
        </div>
    </div>

    <nav class="ws-nav" aria-label="Semanas">
        <a class="button button-secondary button-small" href="{{ route('weekly-summary.show', ['week' => $previousWeek] + $farmQuery) }}">← Semana anterior</a>
        <span class="ws-nav-week"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/></svg>{{ $period }}</span>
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

    <section class="stats-grid ws-stats" aria-label="Cifras de la semana">
        <div class="stat" data-icon="🍼">
            <span class="stat-label">Nacimientos</span>
            <strong class="stat-value">{{ $summary['births']['total'] }}</strong>
            <small class="stat-note">{{ $summary['births']['total'] > 0 ? $summary['births']['females'].' hembras · '.$summary['births']['males'].' machos' : 'Ninguno esta semana' }}</small>
        </div>
        @if ($summary['sections']['reproduction'])
        <div class="stat" data-icon="🐮">
            <span class="stat-label">Partos</span>
            <strong class="stat-value">{{ $summary['calvings'] }}</strong>
            <small class="stat-note">{{ $summary['pregnancies'] }} preñeces · {{ $summary['services'] }} servicios</small>
        </div>
        @endif
        @if ($summary['sections']['weights'])
        <div class="stat" data-icon="⚖️">
            <span class="stat-label">Pesajes</span>
            <strong class="stat-value">{{ $summary['weighings']['count'] }}</strong>
            <small class="stat-note">{{ $summary['weighings']['average_kg'] !== null ? 'Promedio '.$number($summary['weighings']['average_kg']).' kg' : 'Sin pesajes esta semana' }}</small>
        </div>
        @endif
        @if ($summary['sections']['milk'])
        <div class="stat" data-icon="🥛">
            <span class="stat-label">Leche</span>
            <strong class="stat-value">{{ $number($summary['milk']['total']) }} L</strong>
            <small class="stat-note">
                {{ $number($summary['milk']['daily_average']) }} L/día
                @if ($milkChange !== null)
                    · <b @class(['ws-up' => $milkChange >= 0, 'ws-down' => $milkChange < 0])>{{ $milkChange >= 0 ? '▲ +' : '▼ ' }}{{ $number($milkChange) }} %</b> vs. semana anterior
                @endif
            </small>
        </div>
        @endif
    </section>

    <div @class(['ws-columns', 'has-alerts' => $summary['sections']['alerts']])>
    @if ($summary['sections']['alerts'])
    <section class="db-card ws-alerts" aria-labelledby="ws-alerts-title">
        <div class="db-card-head">
            <div class="db-card-title"><span class="db-card-icon db-tone-amber"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3 2 20h20L12 3Z"/><path d="M12 10v4M12 17h.01"/></svg></span><div><h3 id="ws-alerts-title">Alertas vigentes</h3><p>{{ $summary['alerts']['total'] }} por revisar{{ $summary['alerts']['high'] > 0 ? ', '.$summary['alerts']['high'].' urgentes' : '' }}</p></div></div>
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

    <section class="db-card ws-message" aria-labelledby="ws-message-title">
        <div class="db-card-head">
            <div class="db-card-title"><span class="db-card-icon db-tone-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12a8.5 8.5 0 0 1-12.6 7.4L3 21l1.6-5.2A8.5 8.5 0 1 1 21 12Z"/></svg></span><div><h3 id="ws-message-title">Mensaje para WhatsApp</h3><p>Así lo recibirán tu socio o tu equipo</p></div></div>
        </div>
        <div class="ws-chat">
            <pre class="ws-bubble">{{ $whatsappText }}</pre>
        </div>
    </section>
    </div>

    <script>
        document.querySelector('[data-copy-summary]')?.addEventListener('click', async (event) => {
            const button = event.currentTarget;
            await navigator.clipboard?.writeText(button.dataset.copySummary);
            button.textContent = 'Copiado ✓';
        });
    </script>
@endsection
