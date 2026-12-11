<div class="ig-layer md-layer" data-on="1">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Nuevo gasto · Finca El Roble</span>
        <div class="md-grid-2">
            <label class="md-field"><small>Categoría</small><b>💉 Sanidad</b></label>
            <label class="md-field"><small>Fecha</small><b>12 dic 2026</b></label>
            <label class="md-field md-span"><small>Concepto</small><b class="md-typing">Vacuna aftosa · 120 dosis</b></label>
            <label class="md-field"><small>Valor</small><b>$ 480.000</b></label>
            <label class="md-field"><small>Pagado con</small><b>Nequi</b></label>
        </div>
        <span class="md-btn ig-target" data-target="1">Guardar gasto</span>
    </div>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-kpis">
        <div class="md-kpi md-in" style="--i: 0"><small>Ingresos</small><b class="is-up">$12,4 M</b></div>
        <div class="md-kpi md-in" style="--i: 1"><small>Gastos</small><b class="is-down">$7,1 M</b></div>
        <div class="md-kpi md-in" style="--i: 2"><small>Utilidad</small><b>$5,3 M</b><em>▲ 18%</em></div>
    </div>
    <div class="md-card md-in" style="--i: 3">
        <span class="md-title">Ingresos vs. gastos · últimos 6 meses</span>
        <div class="md-bars md-bars-pair">
            @foreach ([[62, 40], [70, 45], [58, 50], [80, 42], [74, 47], [90, 52]] as [$income, $expense])
                <span><i style="--h: {{ $income }}%; --d: {{ $loop->index * 0.08 }}s"></i><i class="is-alt" style="--h: {{ $expense }}%; --d: {{ $loop->index * 0.08 + 0.04 }}s"></i></span>
            @endforeach
        </div>
    </div>
    <span class="md-chip md-chip-float ig-target" data-target="2">Diciembre</span>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-split md-in" style="--i: 0">
        <svg class="md-donut" viewBox="0 0 42 42">
            <circle r="15.9" cx="21" cy="21" style="--c: #2f6a55; --v: 38; --o: 0"></circle>
            <circle r="15.9" cx="21" cy="21" style="--c: #e0693f; --v: 26; --o: -38"></circle>
            <circle r="15.9" cx="21" cy="21" style="--c: #f2b178; --v: 21; --o: -64"></circle>
            <circle r="15.9" cx="21" cy="21" style="--c: #9cc3ad; --v: 15; --o: -85"></circle>
        </svg>
        <ul class="md-legend">
            <li><i style="--c: #2f6a55"></i>Alimentación <b>38%</b></li>
            <li><i style="--c: #e0693f"></i>Sanidad <b>26%</b></li>
            <li class="ig-target" data-target="3"><i style="--c: #f2b178"></i>Mano de obra <b>21%</b></li>
            <li><i style="--c: #9cc3ad"></i>Otros <b>15%</b></li>
        </ul>
    </div>
</div>
