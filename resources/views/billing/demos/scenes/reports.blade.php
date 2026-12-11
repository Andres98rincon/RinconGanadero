<div class="ig-layer md-layer" data-on="1">
    <div class="md-report-grid">
        @foreach ([['📋', 'Inventario del hato', 'Animales por finca y categoría'], ['🐄', 'Reproductivo', 'Preñeces, partos e intervalos'], ['🥛', 'Producción de leche', 'Litros por vaca y por día'], ['⚖️', 'Pesajes y ganancia', 'Ganancia diaria por lote']] as [$icon, $title, $text])
            <div class="md-card md-report md-in {{ $loop->index === 1 ? 'ig-target' : '' }}" style="--i: {{ $loop->index }}" @if ($loop->index === 1) data-target="1" @endif><span>{{ $icon }}</span><b>{{ $title }}</b><small>{{ $text }}</small></div>
        @endforeach
    </div>
</div>
<div class="ig-layer md-layer" data-on="2,3">
    <div class="md-chips md-in" style="--i: 0"><span class="md-chip is-active">El Roble</span><span class="md-chip ig-target" data-target="2">Ene – Dic 2026</span><span class="md-chip">Vacas</span></div>
    <div class="md-card md-in" style="--i: 1">
        <span class="md-title">Reporte reproductivo · 2026</span>
        <div class="md-table">
            <div class="md-row md-row-head"><span>Indicador</span><span>Valor</span><span>Meta</span></div>
            <div class="md-row md-in" style="--i: 2"><span>Tasa de preñez</span><b>78%</b><span>75%</span></div>
            <div class="md-row md-in" style="--i: 3"><span>Intervalo entre partos</span><b>398 días</b><span>400</span></div>
            <div class="md-row md-in" style="--i: 4"><span>Partos del año</span><b>64</b><span>60</span></div>
        </div>
        <div class="md-export">
            <span class="md-btn md-btn-ghost ig-target" data-target="3">⬇ Excel</span><span class="md-btn md-btn-ghost">⬇ PDF</span>
        </div>
    </div>
    <span class="md-toast" data-on-step="3">✓ reporte-reproductivo-2026.xlsx descargado</span>
</div>
