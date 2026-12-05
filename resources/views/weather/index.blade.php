@extends('layouts.app')

@section('title', 'Clima y lluvias')

@section('content')
    @php
        $areaIcons = ['water' => '💧', 'paddocks' => '🌱', 'herd' => '🐄'];
        $areaLabels = ['water' => 'Bebederos', 'paddocks' => 'Potreros', 'herd' => 'Hato'];
        $levelLabels = ['danger' => 'Alerta', 'warning' => 'Atención', 'info' => 'Aviso'];
        $currentCondition = $forecast ? \App\Services\WeatherService::condition($forecast['current']['weather_code']) : null;
        $upcomingDays = $forecast ? array_values(array_filter($forecast['days'], fn (array $day): bool => ! $day['is_past'])) : [];
        $todayForecast = $upcomingDays[0] ?? null;
        $maximumRain = max(1, ...array_map(fn (array $day): float => $day['precipitation_sum'], $upcomingDays ?: [['precipitation_sum' => 1]]));
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow">Clima inteligente</div>
            <h1>Clima y lluvias</h1>
            <p class="page-subtitle">
                @if ($selectedFarm)
                    Pronóstico, alertas y registro de temperatura y humedad de {{ $selectedFarm->name }}.
                @else
                    Pronóstico, alertas y registro de temperatura y humedad de tus fincas.
                @endif
            </p>
        </div>
        @if ($farms->isNotEmpty())
            <div class="page-actions">
                <form class="wx-farm-picker" method="GET" action="{{ route('weather.index') }}">
                    <label class="visually-hidden" for="weather-farm">Finca</label>
                    <select class="control" id="weather-farm" name="farm_id" onchange="this.form.requestSubmit()">
                        @foreach ($farms as $farm)
                            <option value="{{ $farm->id }}" @selected($selectedFarm?->is($farm))>{{ $farm->name }}{{ $farm->hasCoordinates() ? '' : ' · sin ubicación' }}</option>
                        @endforeach
                    </select>
                    <noscript><button class="button button-secondary" type="submit">Ver</button></noscript>
                </form>
                <a class="button button-primary" href="#registro-clima">Registrar medición</a>
            </div>
        @endif
    </div>

    @if ($farms->isEmpty())
        <div class="table-wrap">
            <x-empty-state icon="🌦️" variant="module" title="Aún no tienes fincas activas" description="Registra una finca con su ubicación para consultar el clima." :action-url="auth()->user()->can('create', \App\Models\Farm::class) ? route('farms.create') : null" action-label="Registrar finca" />
        </div>
    @elseif (! $selectedFarm->hasCoordinates())
        <section class="wx-missing-location">
            <span class="wx-missing-icon" aria-hidden="true">📍</span>
            <div>
                <h2>{{ $selectedFarm->name }} todavía no tiene ubicación</h2>
                <p>El pronóstico se consulta con las coordenadas GPS de la finca. Márcala en el mapa o busca su dirección para activar el clima.</p>
            </div>
            @can('update', $selectedFarm)
                <a class="button button-primary" href="{{ route('farms.edit', $selectedFarm) }}#ubicacion">Ubicar la finca</a>
            @endcan
        </section>
    @elseif (! $forecast)
        <div class="notice wx-unavailable" role="status">
            No pudimos consultar el pronóstico en este momento. Intenta de nuevo en unos minutos; tus mediciones siguen disponibles abajo.
        </div>
    @endif

    @if ($forecast)
        <section class="wx-now" aria-label="Clima actual en {{ $selectedFarm->name }}">
            <div class="wx-now-main">
                <span class="wx-now-icon" aria-hidden="true">{{ $currentCondition['icon'] }}</span>
                <div>
                    <span class="wx-now-label">Ahora en {{ $selectedFarm->name }}</span>
                    <strong class="wx-now-temp">{{ number_format($forecast['current']['temperature'], 1, ',', '.') }} °C</strong>
                    <span class="wx-now-condition">{{ $currentCondition['label'] }}@if ($forecast['current']['apparent_temperature'] !== null) · Sensación de {{ number_format($forecast['current']['apparent_temperature'], 1, ',', '.') }} °C @endif</span>
                </div>
                @if ($todayForecast)
                    <dl class="wx-now-range">
                        <div><dt>Máxima</dt><dd>{{ $todayForecast['temperature_max'] !== null ? number_format($todayForecast['temperature_max'], 0).' °' : '—' }}</dd></div>
                        <div><dt>Mínima</dt><dd>{{ $todayForecast['temperature_min'] !== null ? number_format($todayForecast['temperature_min'], 0).' °' : '—' }}</dd></div>
                    </dl>
                @endif
            </div>
            <div class="stats-grid wx-now-stats">
                <div class="stat" data-icon="💧"><span class="stat-label">Humedad relativa</span><strong class="stat-value">{{ $forecast['current']['humidity'] ?? '—' }}<span class="stat-note">%</span></strong></div>
                <div class="stat" data-icon="💨"><span class="stat-label">Viento</span><strong class="stat-value">{{ $forecast['current']['wind_speed'] !== null ? number_format($forecast['current']['wind_speed'], 0) : '—' }}<span class="stat-note">km/h</span></strong></div>
                <div class="stat" data-icon="🌧️"><span class="stat-label">Probabilidad de lluvia hoy</span><strong class="stat-value">{{ $todayForecast['precipitation_probability'] ?? '—' }}<span class="stat-note">%</span></strong></div>
                <div class="stat" data-icon="🌧️"><span class="stat-label">Lluvia de la última semana</span><strong class="stat-value">{{ number_format($forecast['past_precipitation_mm'], 1, ',', '.') }}<span class="stat-note">mm</span></strong></div>
            </div>
        </section>

        <section class="wx-section" aria-labelledby="wx-alerts-title">
            <div class="section-heading farm-animals-heading">
                <div>
                    <h2 id="wx-alerts-title">Alertas de los próximos {{ \App\Services\WeatherAdvisor::ALERT_HORIZON_DAYS }} días</h2>
                    <p>Lluvias fuertes, calor, viento y estado de los potreros según el pronóstico.</p>
                </div>
            </div>
            @if ($alerts === [])
                <div class="wx-alert wx-alert-ok">
                    <span class="wx-alert-icon" aria-hidden="true">✅</span>
                    <div><strong>Sin alertas por ahora</strong><p>El clima de los próximos días es favorable para el pastoreo y las labores de campo.</p></div>
                </div>
            @else
                <div class="wx-alerts">
                    @foreach ($alerts as $alert)
                        <article class="wx-alert wx-alert-{{ $alert['level'] }}" style="--card-index: {{ $loop->index }}">
                            <span class="wx-alert-icon" aria-hidden="true">{{ ['heavy_rain' => '⛈️', 'rain' => '🌧️', 'heat' => '🌡️', 'wind' => '💨', 'saturated_soil' => '🌊', 'dry_spell' => '🏜️'][$alert['kind']] ?? '⚠️' }}</span>
                            <div>
                                <span class="wx-alert-level">{{ $levelLabels[$alert['level']] }}</span>
                                <strong>{{ $alert['title'] }}</strong>
                                <p>{{ $alert['message'] }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="wx-section" aria-labelledby="wx-forecast-title">
            <div class="section-heading farm-animals-heading">
                <div>
                    <h2 id="wx-forecast-title">Pronóstico de lluvia de 7 días</h2>
                    <p>Lluvia esperada (mm), probabilidad y temperaturas máxima y mínima.</p>
                </div>
            </div>
            <div class="wx-days">
                @foreach ($upcomingDays as $day)
                    @php $dayCondition = \App\Services\WeatherService::condition($day['weather_code']); @endphp
                    <article class="wx-day {{ $day['precipitation_sum'] >= \App\Services\WeatherAdvisor::HEAVY_RAIN_MM ? 'is-heavy' : '' }} {{ $day['is_today'] ? 'is-today' : '' }}" style="--card-index: {{ $loop->index }}">
                        <span class="wx-day-name">{{ $day['is_today'] ? 'Hoy' : ucfirst($day['date']->locale('es')->translatedFormat('D j')) }}</span>
                        <span class="wx-day-icon" title="{{ $dayCondition['label'] }}" aria-hidden="true">{{ $dayCondition['icon'] }}</span>
                        <span class="visually-hidden">{{ $dayCondition['label'] }}</span>
                        <span class="wx-day-temp"><strong>{{ $day['temperature_max'] !== null ? number_format($day['temperature_max'], 0) : '—' }}°</strong> {{ $day['temperature_min'] !== null ? number_format($day['temperature_min'], 0) : '—' }}°</span>
                        <span class="wx-day-rain-bar" aria-hidden="true"><span style="--fill: {{ min(100, round($day['precipitation_sum'] / $maximumRain * 100)) }}%"></span></span>
                        <span class="wx-day-rain">{{ number_format($day['precipitation_sum'], 1, ',', '.') }} mm</span>
                        <span class="wx-day-probability">{{ $day['precipitation_probability'] !== null ? $day['precipitation_probability'].' %' : '—' }}</span>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="wx-section" aria-labelledby="wx-tips-title">
            <div class="section-heading farm-animals-heading">
                <div>
                    <h2 id="wx-tips-title">Recomendaciones de revisión</h2>
                    <p>Qué revisar en bebederos, potreros y el hato con el clima de estos días.</p>
                </div>
            </div>
            <div class="wx-tips">
                @foreach ($recommendations as $recommendation)
                    <article class="wx-tip wx-tip-{{ $recommendation['area'] }}" style="--card-index: {{ $loop->index }}">
                        <span class="wx-tip-icon" aria-hidden="true">{{ $areaIcons[$recommendation['area']] }}</span>
                        <span class="wx-tip-area">{{ $areaLabels[$recommendation['area']] }}</span>
                        <h3>{{ $recommendation['title'] }}</h3>
                        <p>{{ $recommendation['message'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($overview->count() > 1)
        <section class="wx-section" aria-labelledby="wx-overview-title">
            <div class="section-heading farm-animals-heading">
                <div>
                    <h2 id="wx-overview-title">Lluvia por finca</h2>
                    <p>Compara la lluvia prevista en cada finca con ubicación registrada.</p>
                </div>
            </div>
            <div class="wx-farms">
                @foreach ($overview as $item)
                    @php $todayCondition = \App\Services\WeatherService::condition($item['today']['weather_code'] ?? null); @endphp
                    <a class="wx-farm {{ $item['farm']->is($selectedFarm) ? 'is-selected' : '' }} {{ ($item['top_alert']['level'] ?? null) === 'danger' ? 'has-danger' : '' }}" href="{{ route('weather.index', ['farm_id' => $item['farm']->id]) }}">
                        <span class="wx-farm-icon" aria-hidden="true">{{ $item['available'] ? $todayCondition['icon'] : '⏳' }}</span>
                        <span class="wx-farm-name"><strong>{{ $item['farm']->name }}</strong><small>{{ $item['farm']->municipality ?: $item['farm']->code }}</small></span>
                        @if ($item['available'])
                            <dl>
                                <div><dt>Hoy</dt><dd>{{ $item['today']['precipitation_probability'] ?? '—' }} %</dd></div>
                                <div><dt>3 días</dt><dd>{{ number_format($item['next_days_rain'], 1, ',', '.') }} mm</dd></div>
                                <div><dt>7 días</dt><dd>{{ number_format($item['week_rain'], 1, ',', '.') }} mm</dd></div>
                            </dl>
                            @if ($item['top_alert'])
                                <span class="wx-farm-alert wx-farm-alert-{{ $item['top_alert']['level'] }}">{{ $item['top_alert']['title'] }}</span>
                            @endif
                        @else
                            <span class="wx-farm-alert">Pronóstico no disponible</span>
                        @endif
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($selectedFarm)
        <section class="wx-section wx-log" id="registro-clima" aria-labelledby="wx-log-title">
            <div class="section-heading farm-animals-heading">
                <div>
                    <h2 id="wx-log-title">Registro de temperatura y humedad</h2>
                    <p>Lecturas automáticas cada hora y mediciones tomadas en la finca.</p>
                </div>
            </div>
            <div class="wx-log-layout">
                <form class="form-panel wx-log-form" method="POST" action="{{ route('weather.readings.store') }}">
                    @csrf
                    <input type="hidden" name="farm_id" value="{{ $selectedFarm->id }}">
                    <div class="form-step">
                        <span class="form-step-number" aria-hidden="true">🌡️</span>
                        <div><h2>Nueva medición</h2><p>Usa el termómetro o higrómetro de la finca.</p></div>
                    </div>
                    <div class="field-grid">
                        <div class="field field-full">
                            <label for="observed_at">Fecha y hora *</label>
                            <input class="control" id="observed_at" name="observed_at" type="datetime-local" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('observed_at', now()->format('Y-m-d\TH:i')) }}" required>
                            @error('observed_at')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="temperature_c">Temperatura (°C) *</label>
                            <input class="control" id="temperature_c" name="temperature_c" type="number" step="0.1" min="-20" max="60" inputmode="decimal" value="{{ old('temperature_c') }}" required>
                            @error('temperature_c')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="relative_humidity">Humedad (%)</label>
                            <input class="control" id="relative_humidity" name="relative_humidity" type="number" step="1" min="0" max="100" inputmode="numeric" value="{{ old('relative_humidity') }}">
                            @error('relative_humidity')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field field-full">
                            <label for="precipitation_mm">Lluvia del pluviómetro (mm)</label>
                            <input class="control" id="precipitation_mm" name="precipitation_mm" type="number" step="0.1" min="0" max="500" inputmode="decimal" value="{{ old('precipitation_mm') }}">
                            @error('precipitation_mm')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field field-full">
                            <label for="notes">Observaciones</label>
                            <textarea class="control" id="notes" name="notes" maxlength="500" rows="2" placeholder="Ej. medición en el establo a la sombra">{{ old('notes') }}</textarea>
                            @error('notes')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="button button-primary" type="submit">Guardar medición</button>
                    </div>
                </form>

                <div class="wx-log-history">
                    @if ($dailySummary->isNotEmpty())
                        <div class="wx-summary" aria-label="Resumen de los últimos 7 días">
                            @foreach ($dailySummary as $summary)
                                <div class="wx-summary-day">
                                    <span class="wx-summary-date">{{ ucfirst($summary['date']->locale('es')->translatedFormat('D j')) }}</span>
                                    <strong>{{ number_format($summary['temperature_max'], 1, ',', '.') }}°</strong>
                                    <span>{{ number_format($summary['temperature_min'], 1, ',', '.') }}°</span>
                                    <small>{{ $summary['humidity'] !== null ? $summary['humidity'].' % HR' : '—' }}</small>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="table-wrap">
                        @if ($readings->isEmpty())
                            <div class="empty-state">
                                <strong>Sin mediciones registradas.</strong>
                                Las lecturas automáticas aparecen al consultar el clima de una finca ubicada, o registra una medición manual.
                            </div>
                        @else
                            <table class="data-table">
                                <thead><tr><th>Fecha y hora</th><th>Temperatura</th><th>Humedad</th><th>Lluvia</th><th>Origen</th></tr></thead>
                                <tbody>
                                    @foreach ($readings as $reading)
                                        <tr>
                                            <td>{{ $reading->observed_at->format('d/m/Y H:i') }}@if ($reading->notes)<span class="animal-sub">{{ $reading->notes }}</span>@endif</td>
                                            <td><strong>{{ number_format((float) $reading->temperature_c, 1, ',', '.') }} °C</strong></td>
                                            <td>{{ $reading->relative_humidity !== null ? $reading->relative_humidity.' %' : '—' }}</td>
                                            <td>{{ $reading->precipitation_mm !== null ? number_format((float) $reading->precipitation_mm, 1, ',', '.').' mm' : '—' }}</td>
                                            <td><span class="tag {{ $reading->source === \App\Models\WeatherReading::SOURCE_MANUAL ? 'tag-warning' : 'tag-muted' }}">{{ \App\Models\WeatherReading::SOURCES[$reading->source] ?? $reading->source }}</span>@if ($reading->recorder)<span class="animal-sub">{{ $reading->recorder->name }}</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
        </section>
    @endif

    <p class="wx-credits">Datos meteorológicos de <a href="https://open-meteo.com/" target="_blank" rel="noopener">Open-Meteo</a> (CC BY 4.0).</p>
@endsection
