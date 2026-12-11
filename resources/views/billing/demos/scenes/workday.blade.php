<div class="ig-layer md-layer" data-on="1">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Nueva jornada</span>
        <div class="md-chips"><span class="md-chip is-active ig-target" data-target="1">💉 Vacunar</span><span class="md-chip">🪱 Desparasitar</span><span class="md-chip">⚖️ Pesar</span></div>
        <div class="md-grid-2">
            <label class="md-field"><small>Lote</small><b>Lote 2 · Vacas paridas</b></label>
            <label class="md-field"><small>Producto</small><b>Aftosa · 2 ml</b></label>
        </div>
        <p class="md-text">32 animales en el lote · Finca El Rincón</p>
        <span class="md-btn">Iniciar jornada</span>
    </div>
</div>
<div class="ig-layer md-layer" data-on="2">
    <div class="md-cam md-in" style="--i: 0">
        <span class="md-cam-frame"><span class="md-tag">214</span><i class="md-scan"></i></span>
        <span class="md-cam-hint">Apunta a la chapeta</span>
    </div>
    <div class="md-card md-scan-result md-in" style="--i: 2">
        <div class="md-animal"><span class="md-avatar">🐄</span><div><b>Lucera · #214</b><small>Leída con la cámara</small></div><span class="md-badge md-badge-ok ig-target" data-target="2">✓ Vacunada</span></div>
    </div>
</div>
<div class="ig-layer md-layer" data-on="3">
    <div class="md-card md-in" style="--i: 0">
        <span class="md-title">Vacunación · Lote 2</span>
        <p class="md-text"><b>29 de 32</b> animales marcados</p>
        <div class="md-progress"><i style="--w: 90%"></i></div>
        <div class="md-chips">
            @foreach (['#214', '#187', '#301', '#156', '#422', '#098'] as $tag)
                <span class="md-chip md-chip-ok md-in" style="--i: {{ $loop->iteration }}">✓ {{ $tag }}</span>
            @endforeach
            <span class="md-chip">+23</span>
        </div>
        <span class="md-alert">📶 Sin señal también: el avance queda guardado en el celular</span>
        <span class="md-btn ig-target" data-target="3">Guardar jornada</span>
    </div>
</div>
