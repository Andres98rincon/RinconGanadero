<div class="ig-layer md-layer" data-on="1,2,3">
    <div class="md-chips md-in" style="--i: 0"><span class="md-chip is-active">Todos</span><span class="md-chip ig-target" data-target="3">Ana Torres</span><span class="md-chip">Carlos Ruiz</span></div>
    <div class="md-card md-in" style="--i: 1">
        @foreach ([['AT', 'Ana Torres', 'editó el peso de Lucera #214', '432 kg', '420 kg', 'hace 5 min'], ['CR', 'Carlos Ruiz', 'registró el ordeño de la tarde', '312 L', null, 'hace 2 h'], ['AT', 'Ana Torres', 'cambió el lote de Canela #187', 'Lote 2', 'Lote 1', 'ayer'], ['AR', 'Andrés Rincón', 'aprobó la venta de 12 novillos', '$53,5 M', null, 'ayer']] as [$initials, $who, $what, $after, $before, $when])
            <div class="md-log md-in {{ $loop->first ? 'ig-target' : '' }}" style="--i: {{ $loop->iteration + 1 }}" @if ($loop->first) data-target="1" @endif>
                <span class="md-avatar md-avatar-text">{{ $initials }}</span>
                <div><b>{{ $who }}</b> {{ $what }}<small>{{ $when }}</small></div>
                @if ($before)<span class="md-diff {{ $loop->first ? 'ig-target' : '' }}" @if ($loop->first) data-target="2" @endif><del>{{ $before }}</del> → <ins>{{ $after }}</ins></span>@else<span class="md-diff"><ins>{{ $after }}</ins></span>@endif
            </div>
        @endforeach
    </div>
</div>
