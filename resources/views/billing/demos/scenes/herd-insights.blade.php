@php($insights = [['high', '🐄', 'Lucera #214 lleva 148 días abierta', 'Sin servicio desde el último parto'], ['high', '📉', 'Lote 3 dejó de ganar peso', 'Bajó de 820 a 410 g/día'], ['mid', '🍼', 'Canela #187 pasó su fecha de parto', 'Esperado hace 9 días'], ['mid', '🥛', 'La leche bajó 12% esta semana', 'Finca El Rincón']])
<div class="ig-layer md-layer" data-on="1">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Alertas del hato · hoy</span>
        @foreach ($insights as [$level, $icon, $title, $detail])
            <div class="md-insight is-{{ $level }} md-in {{ $loop->index === 1 ? 'ig-target' : '' }}" style="--i: {{ $loop->iteration }}" @if ($loop->index === 1) data-target="1" @endif>
                <span>{{ $icon }}</span><div><b>{{ $title }}</b><small>{{ $detail }}</small></div>
            </div>
        @endforeach
    </div>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-card md-in" style="--i: 0">
        <div class="md-animal"><span class="md-avatar">📉</span><div><b>Lote 3 · Levante</b><small>24 novillos · Potrero P4</small></div><span class="md-badge md-badge-out">Urgente</span></div>
        <span class="md-title">Ganancia diaria · últimos pesajes</span>
        <svg class="md-line md-line-down" viewBox="0 0 300 90" preserveAspectRatio="none"><path class="md-area" d="M0 18 L75 22 L150 30 L225 58 L300 70 L300 90 L0 90 Z"></path><path d="M0 18 L75 22 L150 30 L225 58 L300 70"></path></svg>
        <div class="md-axis"><span>Sep</span><span>Oct</span><span>Nov</span><span>Dic</span></div>
        <span class="md-alert md-in ig-target" style="--i: 3" data-target="2">💡 El potrero P4 lleva 41 días ocupado: rota el lote</span>
    </div>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-in" style="--i: 0">
        <div class="md-animal"><span class="md-avatar">🐄</span><div><b>Lucera · #214</b><small>148 días abierta · último parto 15 jul</small></div><span class="md-badge md-badge-out">Vacía</span></div>
        <p class="md-text">Lo ideal son menos de 90 días. Revísala con el veterinario y registra el servicio.</p>
        <div class="md-export"><span class="md-btn md-btn-ghost">Ver animal</span><span class="md-btn ig-target" data-target="3">Programar palpación</span></div>
    </div>
    <span class="md-toast">✓ Palpación agendada para el 14 dic</span>
</div>
