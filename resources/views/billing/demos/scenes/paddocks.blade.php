@php($paddocks = [['P1 · La Loma', 'busy', 'Lote 1 · 32 animales'], ['P2 · El Bajo', 'rest', 'Descansa · día 18'], ['P3 · Guadual', 'ready', 'Listo · 35 días'], ['P4 · Corral', 'rest', 'Descansa · día 9'], ['P5 · Mangón', 'ready', 'Listo · 41 días'], ['P6 · Quebrada', 'busy', 'Lote 2 · 25 animales']])
<div class="ig-layer md-layer" data-on="1,2">
    <div class="md-paddocks">
        @foreach ($paddocks as [$name, $state, $detail])
            <div class="md-paddock is-{{ $state }} md-in {{ $loop->index === 2 ? 'ig-target' : '' }}" style="--i: {{ $loop->index }}" @if ($loop->index === 2) data-target="2" @endif>
                <b>{{ $name }}</b><small>{{ $detail }}</small>
            </div>
        @endforeach
        <span class="md-herd ig-target" data-target="1">🐄 Lote 1</span>
    </div>
    <div class="md-legend md-legend-row"><span><i style="--c: #e0693f"></i>Ocupado</span><span><i style="--c: #f2b178"></i>En descanso</span><span><i style="--c: #2f6a55"></i>Listo</span></div>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Días de descanso</span>
        @foreach ([['P2 · El Bajo', 51, '18 / 35 días'], ['P4 · Corral', 26, '9 / 35 días'], ['P1 · La Loma', 100, 'Listo'], ['P5 · Mangón', 100, 'Listo']] as [$name, $width, $label])
            <div class="md-rank md-in {{ $loop->index === 2 ? 'ig-target' : '' }}" style="--i: {{ $loop->iteration }}" @if ($loop->index === 2) data-target="3" @endif><span>{{ $name }}</span><i class="{{ $width === 100 ? 'is-ok' : '' }}" style="--w: {{ $width }}%; --d: {{ $loop->index * 0.1 }}s"></i><b>{{ $label }}</b></div>
        @endforeach
    </div>
</div>
