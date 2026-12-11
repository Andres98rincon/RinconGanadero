<div class="ig-layer md-layer" data-on="1">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Ordeño de hoy · 12 dic</span>
        <div class="md-table">
            <div class="md-row md-row-head"><span>Vaca</span><span>Mañana</span><span>Tarde</span><span>Total</span></div>
            @foreach ([['Lucera #214', 9.5, 7.0], ['Canela #187', 11.0, 8.5], ['Paloma #301', 8.0, 6.5], ['Estrella #156', 12.5, 9.0]] as [$cow, $am, $pm])
                <div class="md-row md-in" style="--i: {{ $loop->iteration }}"><span>{{ $cow }}</span><span>{{ $am }} L</span><span>{{ $pm }} L</span><b>{{ $am + $pm }} L</b></div>
            @endforeach
        </div>
        <span class="md-btn ig-target" data-target="1">Guardar ordeño</span>
    </div>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-kpis">
        <div class="md-kpi md-in" style="--i: 0"><small>Esta semana</small><b>1.248 L</b><em>▲ 6%</em></div>
        <div class="md-kpi md-in" style="--i: 1"><small>Promedio por vaca</small><b>14,2 L</b></div>
    </div>
    <div class="md-card md-in" style="--i: 2">
        <span class="md-title">Litros por día</span>
        <svg class="md-line" viewBox="0 0 300 90" preserveAspectRatio="none"><path class="md-area" d="M0 70 L50 60 L100 64 L150 44 L200 48 L250 30 L300 24 L300 90 L0 90 Z"></path><path d="M0 70 L50 60 L100 64 L150 44 L200 48 L250 30 L300 24"></path></svg>
        <div class="md-axis"><span>Lun</span><span>Mar</span><span>Mié</span><span>Jue</span><span>Vie</span><span>Sáb</span><span class="ig-target" data-target="2">Dom</span></div>
    </div>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Mejores vacas del mes</span>
        @foreach ([['🥇 Estrella #156', 100, '21,5 L/día'], ['🥈 Canela #187', 91, '19,5 L/día'], ['🥉 Lucera #214', 77, '16,5 L/día'], ['Paloma #301', 68, '14,5 L/día']] as [$cow, $width, $liters])
            <div class="md-rank md-in {{ $loop->first ? 'ig-target' : '' }}" style="--i: {{ $loop->iteration }}" @if ($loop->first) data-target="3" @endif><span>{{ $cow }}</span><i style="--w: {{ $width }}%; --d: {{ $loop->index * 0.1 }}s"></i><b>{{ $liters }}</b></div>
        @endforeach
    </div>
</div>
