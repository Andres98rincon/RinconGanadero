@extends('layouts.app')

@section('title', 'Reportes ganaderos')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow">Análisis de gestión</div>
            <h1>Reportes ganaderos</h1>
            <p class="page-subtitle">Consulta el desempeño del hato y descarga informes listos para compartir.</p>
        </div>
        <div class="detail-actions report-actions no-print">
            <a class="button button-secondary" href="{{ route('reports.export', $filters) }}">Descargar CSV</a>
            <button class="button button-primary" type="button" data-print>Imprimir esta página / PDF</button>
        </div>
    </div>

    <form class="filter-bar report-filter-bar no-print" method="GET" action="{{ route('reports.index') }}">
        <div class="field">
            <label for="report">Informe</label>
            <select class="control" id="report" name="report" required>
                @foreach ($reports as $value => $label)
                    <option value="{{ $value }}" @selected($report === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="from">Desde</label>
            <input class="control" id="from" type="date" name="from" value="{{ $filters['from'] }}" max="{{ today()->toDateString() }}" required>
        </div>
        <div class="field">
            <label for="to">Hasta</label>
            <input class="control" id="to" type="date" name="to" value="{{ $filters['to'] }}" max="{{ today()->toDateString() }}" required>
        </div>
        <div class="field">
            <label for="farm_id">Finca</label>
            <select class="control" id="farm_id" name="farm_id">
                <option value="">Todas las fincas</option>
                @foreach ($farms as $farm)
                    <option value="{{ $farm->id }}" @selected((string) ($filters['farm_id'] ?? '') === (string) $farm->id)>{{ $farm->code }} · {{ $farm->name }}</option>
                @endforeach
            </select>
        </div>
        <button class="button button-secondary" type="submit">Generar reporte</button>
        <a class="button button-secondary" href="{{ route('reports.index', ['report' => $report]) }}">Limpiar filtros</a>
    </form>

    <div class="report-context">
        <div>
            <span class="eyebrow">Informe seleccionado</span>
            <h2>{{ $reports[$report] }}</h2>
            <p>{{ $description }}</p>
        </div>
        <div class="report-context-period">
            @if ($report === 'inventory')
                Corte al {{ today()->format('d/m/Y') }}
            @else
                Período {{ \Illuminate\Support\Carbon::parse($filters['from'])->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($filters['to'])->format('d/m/Y') }}
            @endif
            @if (! empty($filters['farm_id']))
                <span>Finca: {{ $farms->firstWhere('id', (int) $filters['farm_id'])?->name ?? 'Seleccionada' }}</span>
            @endif
        </div>
    </div>

    <section class="stats-grid" aria-label="Indicadores del reporte">
        @foreach ($summaryCards as $card)
            <div @class(['stat', 'is-long' => mb_strlen((string) $card['value']) > 11])>
                <span class="stat-label">{{ $card['label'] }}</span>
                <strong class="stat-value">{{ $card['value'] }}</strong>
                @if (! empty($card['note']))
                    <span class="stat-note">{{ $card['note'] }}</span>
                @endif
            </div>
        @endforeach
    </section>

    <section class="table-wrap report-table-wrap" aria-label="{{ $reports[$report] }}">
        <div class="report-table-heading">
            <div class="report-table-title">
                <span class="report-table-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M3 5h18M3 12h18M3 19h18M8 5v14"/></svg></span>
                <div>
                <h2>Detalle del informe</h2>
                <p>{{ number_format($rows->total()) }} registros · Página {{ $rows->currentPage() }} de {{ max($rows->lastPage(), 1) }}</p>
                </div>
            </div>
            <a class="button button-secondary no-print" href="{{ route('reports.export', $filters) }}">Exportar todos los registros</a>
        </div>
        @if ($rows->isEmpty())
            <div class="empty-state">
                <strong>No hay datos para los filtros seleccionados.</strong>
                Amplía el período o selecciona otra finca para consultar este reporte.
            </div>
        @else
            @php
                $tagColumns = ['ear_tag', 'animal_ear_tag'];
                $nameColumns = ['name', 'animal_name'];
                $numberColumns = ['current_weight_kg', 'weight_kg', 'record_count', 'total_liters', 'average_liters', 'maximum_daily_liters', 'calf_count', 'transaction_count'];
                $moneyColumns = ['current_valuation', 'amount', 'total_amount'];
                $badgeColumns = ['event_type', 'movement_type', 'type', 'diagnosis_result'];
                $positiveValues = ['Preñada', 'Ingreso', 'Parto'];
                $negativeValues = ['No preñada', 'Gasto'];
            @endphp
            <table class="data-table report-table">
                <thead>
                    <tr>
                        @foreach ($columns as $key => $label)
                            <th @class(['is-num' => in_array($key, [...$numberColumns, ...$moneyColumns], true)])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $key => $label)
                                @php $value = (string) ($row[$key] ?? '—'); @endphp
                                @if ($value === '—' || $value === '')
                                    <td class="is-empty" data-label="{{ $label }}">—</td>
                                @elseif (in_array($key, $tagColumns, true))
                                    <td data-label="{{ $label }}"><span class="report-tag">{{ $value }}</span></td>
                                @elseif (in_array($key, $nameColumns, true))
                                    <td data-label="{{ $label }}"><span class="report-name"><span class="report-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($value, 0, 1)) }}</span>{{ $value }}</span></td>
                                @elseif ($key === 'sex')
                                    <td data-label="{{ $label }}"><span @class(['report-sex', 'is-female' => $value === 'Hembra', 'is-male' => $value === 'Macho'])>{{ $value === 'Hembra' ? '♀' : ($value === 'Macho' ? '♂' : '•') }} {{ $value }}</span></td>
                                @elseif (in_array($key, $moneyColumns, true))
                                    <td class="is-num" data-label="{{ $label }}">
                                        @if (str_starts_with($value, '$'))<strong class="report-money">{{ $value }}</strong>@else<span class="report-muted-pill">{{ $value }}</span>@endif
                                    </td>
                                @elseif (in_array($key, $numberColumns, true))
                                    <td class="is-num" data-label="{{ $label }}"><strong>{{ $value }}</strong></td>
                                @elseif (in_array($key, $badgeColumns, true))
                                    <td data-label="{{ $label }}"><span @class(['report-badge', 'is-positive' => in_array($value, $positiveValues, true), 'is-negative' => in_array($value, $negativeValues, true)])>{{ $value }}</span></td>
                                @else
                                    <td data-label="{{ $label }}">{{ $value }}</td>
                                @endif
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <div class="pagination no-print">
                <span>Mostrando {{ $rows->firstItem() }}–{{ $rows->lastItem() }} de {{ $rows->total() }}</span>
                {{ $rows->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
    <p class="report-footnote">Los reportes reflejan los registros disponibles en el sistema y respetan la finca y el período seleccionados. Las exportaciones incluyen el conjunto completo de resultados, no solo la página visible.</p>
@endsection
