<div class="ig-layer md-layer" data-on="1">
    <div class="md-card md-in" style="--i: 0">
        <div class="md-chips"><span class="md-chip">Compra</span><span class="md-chip is-active">Venta</span><span class="md-chip">Traslado</span></div>
        <div class="md-grid-2">
            <label class="md-field"><small>Animales</small><b>12 novillos · Lote 3</b></label>
            <label class="md-field"><small>Peso total</small><b>5.460 kg</b></label>
            <label class="md-field"><small>Comprador</small><b>Frigorífico del Llano</b></label>
            <label class="md-field"><small>Valor</small><b>$ 53.508.000</b></label>
        </div>
        <span class="md-btn ig-target" data-target="1">Registrar venta</span>
    </div>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-transfer">
        <div class="md-farm md-in" style="--i: 0"><b>El Roble</b><small>248 → <em>240</em> animales</small></div>
        <div class="md-road"><span class="md-truck">🚚</span></div>
        <div class="md-farm md-in ig-target" data-target="2" style="--i: 1"><b>La Esperanza</b><small>96 → <em>104</em> animales</small></div>
    </div>
    <p class="md-text md-center md-in" style="--i: 2">8 vaconas trasladadas · guía de movilización ICA 77821</p>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Historial de movimientos</span>
        @foreach ([['Venta', 'out', '12 novillos', 'Frigorífico del Llano', '12 dic'], ['Traslado', 'move', '8 vaconas', 'El Roble → La Esperanza', '10 dic'], ['Compra', 'in', '1 toro Gyr', 'Hacienda San José', '2 dic'], ['Nacimiento', 'in', '3 terneros', 'El Roble', '28 nov']] as [$type, $tone, $animals, $detail, $date])
            <div class="md-row md-row-move md-in {{ $loop->first ? 'ig-target' : '' }}" style="--i: {{ $loop->iteration }}" @if ($loop->first) data-target="3" @endif><span class="md-badge md-badge-{{ $tone }}">{{ $type }}</span><b>{{ $animals }}</b><small>{{ $detail }}</small><small>{{ $date }}</small></div>
        @endforeach
    </div>
</div>
