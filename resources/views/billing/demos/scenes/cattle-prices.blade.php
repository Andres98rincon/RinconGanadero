<div class="ig-layer md-layer" data-on="1">
    <div class="md-kpis md-kpis-4">
        @foreach ([['Novillo gordo', '$9.850', '▲ 2,1%', 'is-up'], ['Vaca gorda', '$8.120', '▲ 1,4%', 'is-up'], ['Ternero macho', '$11.300', '▼ 0,8%', 'is-down'], ['Vacona', '$9.400', '▲ 0,6%', 'is-up']] as [$category, $price, $change, $tone])
            <div class="md-kpi md-in {{ $loop->first ? 'ig-target' : '' }}" style="--i: {{ $loop->index }}" @if ($loop->first) data-target="1" @endif><small>{{ $category }}</small><b>{{ $price }}<sub>/kg</sub></b><em class="{{ $tone }}">{{ $change }}</em></div>
        @endforeach
    </div>
    <p class="md-text md-center md-in" style="--i: 4">Precios de referencia de subasta · actualizados esta semana</p>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Novillo gordo · últimos 12 meses</span>
        <svg class="md-line" viewBox="0 0 300 100" preserveAspectRatio="none"><path class="md-area" d="M0 80 L25 76 L50 78 L75 70 L100 66 L125 68 L150 58 L175 52 L200 54 L225 44 L250 38 L275 34 L300 26 L300 100 L0 100 Z"></path><path d="M0 80 L25 76 L50 78 L75 70 L100 66 L125 68 L150 58 L175 52 L200 54 L225 44 L250 38 L275 34 L300 26"></path></svg>
        <div class="md-axis"><span>Ene</span><span>Mar</span><span>May</span><span>Jul</span><span>Sep</span><span class="ig-target" data-target="2">Dic</span></div>
    </div>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-value md-in" style="--i: 0">
        <small>Valor estimado de tu hato hoy</small>
        <b class="md-big ig-target" data-target="3">$ 1.284.600.000</b>
        <div class="md-legend md-legend-row"><span><i style="--c: #2f6a55"></i>142 vacas</span><span><i style="--c: #e0693f"></i>58 novillos</span><span><i style="--c: #f2b178"></i>48 terneros</span></div>
    </div>
</div>
