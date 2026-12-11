@extends('layouts.app')

@section('title', 'Alertas del hato')

@php
    $groupIcons = ['Reproducción' => '❤️', 'Partos' => '🐄', 'Ganancia de peso' => '⚖️', 'Leche' => '🥛'];
@endphp

@section('content')
    <div class="page-head ins-hero">
        <div>
            <div class="eyebrow">Lo que dicen tus datos</div>
            <h1>Alertas del hato</h1>
            <p class="page-subtitle">Problemas detectados en los partos, servicios, pesajes y ordeños. Se revisan solas todos los días.</p>
        </div>
        <a class="button" href="{{ route('weekly-summary.show') }}">Resumen semanal →</a>
    </div>

    <section class="stats-grid ins-stats" aria-label="Resumen de alertas">
        <div @class(['stat', 'is-urgent' => $highCount > 0]) data-icon="🚨"><span class="stat-label">{{ $highCount === 1 ? 'Urgente' : 'Urgentes' }}</span><strong class="stat-value">{{ $highCount }}</strong></div>
        <div class="stat" data-icon="🔎"><span class="stat-label">Para revisar</span><strong class="stat-value">{{ max($total - $highCount, 0) }}</strong></div>
        <div class="stat" data-icon="📋"><span class="stat-label">Alertas en total</span><strong class="stat-value">{{ $total }}</strong></div>
        <div class="stat" data-icon="🗂️"><span class="stat-label">Tipos con alertas</span><strong class="stat-value">{{ $groupCounts->count() }}</strong></div>
    </section>

    <form class="ins-filters" method="GET" action="{{ route('insights.index') }}">
        @if ($farms->count() > 1)
            <select class="control" name="farm_id" aria-label="Finca" onchange="this.form.submit()">
                <option value="">Todas las fincas</option>
                @foreach ($farms as $farm)
                    <option value="{{ $farm->id }}" @selected(($filters['farm_id'] ?? null) == $farm->id)>{{ $farm->name }}</option>
                @endforeach
            </select>
        @endif
        <div class="ins-chips" role="group" aria-label="Tipo de alerta">
            <a @class(['ins-chip', 'is-active' => ! isset($filters['group'])]) href="{{ route('insights.index', array_filter(['farm_id' => $filters['farm_id'] ?? null])) }}">Todas <b>{{ $total }}</b></a>
            @foreach ($groupCounts as $group => $count)
                <a @class(['ins-chip', 'is-active' => ($filters['group'] ?? null) === $group]) href="{{ route('insights.index', array_filter(['farm_id' => $filters['farm_id'] ?? null, 'group' => $group])) }}">{{ $groupIcons[$group] ?? '•' }} {{ $group }} <b>{{ $count }}</b></a>
            @endforeach
        </div>
    </form>

    @if ($insights->isEmpty())
        <div class="ins-empty">
            <span aria-hidden="true">✅</span>
            <strong>Todo en orden</strong>
            <p>No encontramos vacas abiertas por mucho tiempo, partos atrasados, caídas de leche ni lotes ganando menos peso. Mientras más partos, pesajes y ordeños registres, más finas son estas alertas.</p>
        </div>
    @else
        <ol class="ins-list">
            @foreach ($insights as $insight)
                @php $group = App\Http\Controllers\HerdInsightController::TYPE_LABELS[$insight['type']]; @endphp
                <li @class(['ins-item', 'is-high' => $insight['severity'] === 'high'])>
                    <span class="ins-icon" aria-hidden="true">{{ $groupIcons[$group] ?? '•' }}</span>
                    <div class="ins-main">
                        <div class="ins-meta">
                            <span class="ins-severity">{{ $insight['severity'] === 'high' ? 'Urgente' : 'Revisar' }}</span>
                            <span>{{ $group }}</span>
                            @if ($farms->count() > 1)<span>· {{ $farmNames[$insight['farm_id']] ?? '' }}</span>@endif
                        </div>
                        <strong>{{ $insight['title'] }}</strong>
                        <p>{{ $insight['body'] }}</p>
                    </div>
                    <a class="button button-secondary button-small" href="{{ $insight['url'] }}">Revisar →</a>
                </li>
            @endforeach
        </ol>
    @endif
@endsection
