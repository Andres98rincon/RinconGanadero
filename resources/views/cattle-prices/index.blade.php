@extends('layouts.app')

@section('title', 'Precios del ganado')

@section('content')
    @php
        $money = fn (?float $value): string => $value === null ? '—' : '$'.number_format($value, 0, ',', '.');
        $unitLabel = fn (string $unit): string => $unit === 'head' ? 'por cabeza' : 'por kg en pie';
        $zoneLabel = \App\Models\CattlePrice::zoneLabel($zone);
        $isUpdatedToday = $lastUpdate?->isToday() ?? false;
        $zonesWithData = collect($zones)->keys()->filter(fn (string $zoneKey): bool => collect($matrix)->pluck($zoneKey)->filter()->isNotEmpty());
        $pricedByKilogram = collect($categories)->filter(fn (array $item): bool => $item['unit'] === 'kg' && $item['latest']);
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow">Mercado / Ganado en pie</div>
            <h1>Precios del ganado</h1>
            <p class="page-subtitle">Consulte el precio por zona y tipo de animal, y compare con días anteriores.</p>
        </div>
        <div class="page-actions">
            <a class="button button-secondary" href="{{ route('cattle-prices.data', ['zone' => $zone, 'range' => $range]) }}" target="_blank" rel="noopener" data-no-loader><span aria-hidden="true">🔗</span> Consulta JSON</a>
            @can('finance.valuations.create')
                <a class="button button-primary" href="{{ route('cattle-prices.create', ['zone' => $zone]) }}"><span aria-hidden="true">✍️</span> Registrar precios de hoy</a>
            @endcan
        </div>
    </div>

    <nav class="price-zones" aria-label="Zonas">
        @foreach ($zones as $zoneKey => $label)
            <a class="price-zone {{ $zoneKey === $zone ? 'is-active' : '' }}" href="{{ route('cattle-prices.index', ['zone' => $zoneKey, 'range' => $range, 'category' => $category]) }}" @if ($zoneKey === $zone) aria-current="page" @endif>
                {{ $label }}
                @if ($zonesWithData->contains($zoneKey))<span class="price-zone-dot" aria-label="con precios"></span>@endif
            </a>
        @endforeach
    </nav>

    <div class="price-update {{ $isUpdatedToday ? 'is-fresh' : 'is-stale' }}" role="status">
        <span aria-hidden="true">{{ $isUpdatedToday ? '✅' : '⏰' }}</span>
        <p>
            @if (! $lastUpdate)
                <strong>Aún no hay precios para {{ $zoneLabel }}.</strong> Registre los precios del día con lo que reporten la subasta, la feria o los comisionistas de la zona.
            @elseif ($isUpdatedToday)
                <strong>{{ $zoneLabel }} está al día.</strong> Última actualización: hoy, {{ $lastUpdate->translatedFormat('d \d\e F') }}.
            @else
                <strong>Los precios de {{ $zoneLabel }} no se han actualizado hoy.</strong> Último registro: {{ $lastUpdate->translatedFormat('l d \d\e F') }} ({{ $lastUpdate->diffForHumans() }}).
            @endif
        </p>
        @if (! $isUpdatedToday)
            @can('finance.valuations.create')
                <a class="button button-secondary" href="{{ route('cattle-prices.create', ['zone' => $zone]) }}">Actualizar</a>
            @endcan
        @endif
    </div>

    <section class="price-grid" aria-label="Precios por tipo de animal en {{ $zoneLabel }}">
        @foreach ($categories as $item)
            <a class="price-card price-tone-{{ $item['tone'] }} {{ $item['key'] === $category ? 'is-selected' : '' }} {{ $item['latest'] ? '' : 'is-empty' }}" href="{{ route('cattle-prices.index', ['zone' => $zone, 'range' => $range, 'category' => $item['key']]) }}#comparativa">
                <div class="price-card-head">
                    <span class="price-card-icon"><x-cattle-icon :type="$item['icon']" /></span>
                    <div>
                        <h2>{{ $item['label'] }}</h2>
                        <small>{{ $item['age'] }}</small>
                    </div>
                </div>
                <div class="price-card-value">
                    <strong>{{ $money($item['latest']['price'] ?? null) }}</strong>
                    <span>{{ $unitLabel($item['unit']) }}</span>
                </div>
                @if ($item['change_pct'] !== null)
                    <span class="price-change {{ $item['change'] > 0 ? 'is-up' : ($item['change'] < 0 ? 'is-down' : 'is-flat') }}">
                        {{ $item['change'] > 0 ? '▲' : ($item['change'] < 0 ? '▼' : '■') }}
                        {{ $item['change'] > 0 ? '+' : ($item['change'] < 0 ? '−' : '') }}{{ $money(abs($item['change'])) }} ({{ $item['change_pct'] > 0 ? '+' : '' }}{{ number_format($item['change_pct'], 1, ',', '.') }} %)
                        <small>vs {{ \Illuminate\Support\Carbon::parse($item['previous']['date'])->format('d/m') }}</small>
                    </span>
                @elseif ($item['latest'])
                    <span class="price-change is-flat">Primer registro</span>
                @else
                    <span class="price-change is-flat">Sin precio registrado</span>
                @endif
                @if ($item['sparkline'])
                    <svg class="price-sparkline" viewBox="0 0 120 36" preserveAspectRatio="none" aria-hidden="true"><polyline points="{{ $item['sparkline'] }}"/></svg>
                @endif
                <dl class="price-card-facts">
                    <div><dt>7 días</dt><dd class="{{ ($item['change_week_pct'] ?? 0) > 0 ? 'is-up' : (($item['change_week_pct'] ?? 0) < 0 ? 'is-down' : '') }}">{{ $item['change_week_pct'] !== null ? ($item['change_week_pct'] > 0 ? '+' : '').number_format($item['change_week_pct'], 1, ',', '.').' %' : '—' }}</dd></div>
                    <div><dt>30 días</dt><dd class="{{ ($item['change_month_pct'] ?? 0) > 0 ? 'is-up' : (($item['change_month_pct'] ?? 0) < 0 ? 'is-down' : '') }}">{{ $item['change_month_pct'] !== null ? ($item['change_month_pct'] > 0 ? '+' : '').number_format($item['change_month_pct'], 1, ',', '.').' %' : '—' }}</dd></div>
                    <div><dt>Fecha</dt><dd>{{ $item['latest'] ? \Illuminate\Support\Carbon::parse($item['latest']['date'])->format('d/m/Y') : '—' }}</dd></div>
                </dl>
                @if ($item['latest']['source'] ?? null)
                    <small class="price-card-source">Fuente: {{ $item['latest']['source'] }}</small>
                @endif
            </a>
        @endforeach
    </section>

    <div class="db price-chart-wrap">
    <section class="db-card price-chart-card" id="comparativa" aria-labelledby="price-chart-title">
        <div class="db-card-head">
            <div class="db-card-title">
                <span class="db-card-icon db-tone-green"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg></span>
                <div>
                    <h3 id="price-chart-title">{{ $categoryOptions[$category]['label'] }}: comparación por zona</h3>
                    <p>Precio {{ $unitLabel($categoryOptions[$category]['unit']) }} en los últimos {{ $range }} días</p>
                </div>
            </div>
            <div class="price-ranges" role="group" aria-label="Periodo">
                @foreach ($ranges as $rangeOption)
                    <a class="price-range {{ $rangeOption === $range ? 'is-active' : '' }}" href="{{ route('cattle-prices.index', ['zone' => $zone, 'range' => $rangeOption, 'category' => $category]) }}#comparativa">{{ $rangeOption }} d</a>
                @endforeach
            </div>
        </div>

        @if (empty($comparison['series']))
            <x-empty-state icon="📈" variant="search" title="Sin datos para graficar" description="Registre precios de esta categoría en una o varias zonas para ver la comparación por días." />
        @else
            <div class="db-legend price-legend">
                @foreach ($comparison['series'] as $line)
                    <span><i class="db-dot" style="background: {{ $line['color'] }}"></i>{{ $line['label'] }} · <strong>{{ $money($line['latest']) }}</strong></span>
                @endforeach
            </div>
            <div class="db-line-chart price-line-chart">
                <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-labelledby="price-svg-title" preserveAspectRatio="none">
                    <title id="price-svg-title">Evolución del precio de {{ $categoryOptions[$category]['label'] }} por zona</title>
                    <line class="db-gridline" x1="16" y1="16" x2="{{ $chartWidth - 16 }}" y2="16"/>
                    <line class="db-gridline" x1="16" y1="{{ $chartHeight / 2 }}" x2="{{ $chartWidth - 16 }}" y2="{{ $chartHeight / 2 }}"/>
                    <line class="db-gridline" x1="16" y1="{{ $chartHeight - 16 }}" x2="{{ $chartWidth - 16 }}" y2="{{ $chartHeight - 16 }}"/>
                    @foreach ($comparison['series'] as $line)
                        <polyline class="price-line" points="{{ $line['line'] }}" style="stroke: {{ $line['color'] }}"/>
                        @foreach ($line['points'] as $point)
                            <circle class="price-point" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3.5" style="fill: {{ $line['color'] }}"><title>{{ $line['label'] }} · {{ \Illuminate\Support\Carbon::parse($point['date'])->format('d/m/Y') }}: {{ $money($point['price']) }}</title></circle>
                        @endforeach
                    @endforeach
                </svg>
                <span class="db-chart-max">Máx. {{ $money($comparison['maximum']) }}</span>
                <span class="price-chart-min">Mín. {{ $money($comparison['minimum']) }}</span>
                <div class="price-chart-dates"><span>{{ \Illuminate\Support\Carbon::parse($comparison['start'])->format('d/m/Y') }}</span><span>Hoy</span></div>
            </div>
        @endif
    </section>
    </div>

    <div class="price-bottom">
        @if ($zonesWithData->isNotEmpty())
            <section class="table-wrap price-matrix" aria-labelledby="price-matrix-title">
                <div class="farm-animals-heading p-4">
                    <div><h2 id="price-matrix-title">Último precio por zona</h2><p>Compare regiones: cada celda es el registro más reciente.</p></div>
                </div>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Tipo de animal</th>
                            @foreach ($zonesWithData as $zoneKey)
                                <th scope="col">{{ $zones[$zoneKey] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($categoryOptions as $categoryKey => $categoryOption)
                            <tr>
                                <th scope="row"><span class="price-matrix-name"><x-cattle-icon :type="$categoryOption['icon']" class="price-tone-{{ $categoryOption['tone'] }}" /> {{ $categoryOption['label'] }}</span></th>
                                @foreach ($zonesWithData as $zoneKey)
                                    <td>{{ $money($matrix[$categoryKey][$zoneKey]) }}@if ($matrix[$categoryKey][$zoneKey] !== null)<small>{{ $categoryOption['unit'] === 'head' ? '/cab.' : '/kg' }}</small>@endif</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        @endif

        @if ($pricedByKilogram->isNotEmpty())
            <section class="form-panel price-calculator" data-price-calculator>
                <h2>¿Cuánto vale mi animal?</h2>
                <p>Peso en pie × precio por kilo en {{ $zoneLabel }}.</p>
                <div class="field-grid">
                    <div class="field">
                        <label for="calculator_category">Tipo de animal</label>
                        <select class="control" id="calculator_category" data-price-category data-no-select2>
                            @foreach ($pricedByKilogram as $item)
                                <option value="{{ $item['key'] }}" data-price="{{ $item['latest']['price'] }}">{{ $item['label'] }} · {{ $money($item['latest']['price']) }}/kg</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="calculator_weight">Peso (kg)</label>
                        <input class="control" id="calculator_weight" type="number" min="1" step="1" inputmode="numeric" placeholder="Ej.: 420" data-price-weight>
                    </div>
                </div>
                <output class="price-calculator-result" data-price-result aria-live="polite">Escriba el peso para estimar el valor.</output>
            </section>
        @endif
    </div>

    <p class="price-sources">
        Los precios los registra su equipo a partir de subastas, ferias y comisionistas de cada zona. Referencias públicas para consultar:
        <a href="https://www.fedegan.org.co/estadisticas/precios" target="_blank" rel="noopener">FEDEGAN · Precios</a> (uso informativo, citando la fuente) y los boletines de las subastas ganaderas regionales.
    </p>
@endsection
