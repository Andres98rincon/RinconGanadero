@extends('layouts.app')

@section('title', 'Modo jornada')

@section('content')
    <div class="wd-app" data-workday-app
        data-store-url="{{ route('workday.store') }}"
        data-today="{{ today()->toDateString() }}"
        data-user="{{ auth()->id() }}">
        <script type="application/json" data-workday-animals>@json($animals)</script>
        <script type="application/json" data-workday-tasks>@json($tasks)</script>

        <div class="page-head wd-page-head">
            <div>
                <div class="eyebrow">Trabajo en la manga</div>
                <h1>Modo jornada</h1>
                <p class="page-subtitle">Vacuna, desparasita o pesa todo un lote marcando animal por animal. Al final guardas todo de una vez.</p>
            </div>
        </div>

        @if ($tasks === [])
            <div class="wd-card">Tu usuario no tiene permiso para registrar tareas de jornada.</div>
        @else
            <div class="wd-layout">
            {{-- 1. Preparar --}}
            <form class="wd-card wd-setup" data-workday-setup novalidate data-no-loader>
                <h2><span class="wd-step">1</span> ¿Qué van a hacer hoy?</h2>
                <div class="wd-task-grid" role="radiogroup" aria-label="Tarea">
                    @foreach ($tasks as $type => $task)
                        <label class="wd-task">
                            <input type="radio" name="event_type" value="{{ $type }}" @checked($loop->first)>
                            <span class="wd-task-icon" aria-hidden="true">{{ $task['icon'] }}</span>
                            <span>{{ $task['label'] }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="wd-fields">
                    <div class="field" data-hide-for="weighing">
                        <label for="wd-title">Producto o descripción *</label>
                        <input class="control" id="wd-title" name="title" maxlength="150" placeholder="Ej.: Vacuna contra aftosa">
                        <span class="field-error" data-error-for="title"></span>
                    </div>
                    <div class="field">
                        <label for="wd-date">Fecha *</label>
                        <input class="control" id="wd-date" type="date" name="event_date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required>
                        <span class="field-error" data-error-for="event_date"></span>
                    </div>
                    <div class="field" data-hide-for="weighing">
                        <label for="wd-cost">Costo por animal (opcional)</label>
                        <input class="control" id="wd-cost" type="number" inputmode="decimal" name="cost" min="0" step="0.01">
                        <span class="field-error" data-error-for="cost"></span>
                    </div>
                    <div class="field" data-hide-for="weighing health_check">
                        <label for="wd-due">Próxima dosis (opcional)</label>
                        <input class="control" id="wd-due" type="date" name="due_date">
                        <span class="field-error" data-error-for="due_date"></span>
                    </div>
                    <div class="field">
                        <label for="wd-farm">Finca</label>
                        <select class="control" id="wd-farm" name="farm" data-no-select2>
                            @if ($farms->count() > 1)<option value="">Todas mis fincas</option>@endif
                            @foreach ($farms as $farm)
                                <option value="{{ $farm->id }}">{{ $farm->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field" @if ($paddocks->isEmpty()) hidden @endif>
                        <label for="wd-paddock">Lote / potrero</label>
                        <select class="control" id="wd-paddock" name="paddock" data-no-select2>
                            <option value="">Todos los animales</option>
                            @foreach ($paddocks as $paddock)
                                <option value="{{ $paddock->id }}" data-farm="{{ $paddock->farm_id }}">{{ $paddock->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field wd-field-wide">
                        <label for="wd-notes">Observaciones (opcional)</label>
                        <textarea class="control" id="wd-notes" name="description" rows="2" maxlength="10000" data-voice-ready="true"></textarea>
                    </div>
                </div>
                <footer class="wd-actions">
                    <span class="wd-hint" data-setup-count></span>
                    <button class="button button-primary" type="submit">Empezar jornada →</button>
                </footer>
            </form>

            <aside class="wd-guide" aria-labelledby="wd-guide-title">
                <h2 id="wd-guide-title">Así funciona</h2>
                <ol class="wd-guide-steps">
                    <li><span aria-hidden="true">1</span><div><strong>Prepara la jornada</strong><p>Elige la tarea, el producto y el lote que van a trabajar.</p></div></li>
                    <li><span aria-hidden="true">2</span><div><strong>Marca cada animal</strong><p>Lee la chapeta con la cámara, escríbela o tócala en la lista.</p></div></li>
                    <li><span aria-hidden="true">3</span><div><strong>Guarda una sola vez</strong><p>Todo queda en la ficha de cada animal y la próxima dosis en el calendario.</p></div></li>
                </ol>
                <p class="wd-guide-tip"><span aria-hidden="true">📶</span> ¿Sin señal en la manga? Sigue marcando: el avance queda en este dispositivo y guardas cuando vuelva el internet.</p>
            </aside>
            </div>

            {{-- 2. Trabajar --}}
            <section class="wd-work" data-workday-work hidden>
                <div class="wd-card wd-bar">
                    <div class="wd-bar-title">
                        <span class="wd-task-icon" data-work-icon aria-hidden="true"></span>
                        <div>
                            <strong data-work-title></strong>
                            <small data-work-meta></small>
                        </div>
                        <button type="button" class="wd-link" data-edit-setup>Cambiar</button>
                    </div>
                    <div class="wd-progress" role="progressbar" aria-valuemin="0" data-progress>
                        <span data-progress-fill></span>
                    </div>
                    <p class="wd-progress-text" data-progress-text></p>
                </div>

                <div class="wd-card wd-capture">
                    <button type="button" class="wd-scan" data-scan-open>
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3"/><rect x="7" y="9" width="10" height="6" rx="1"/></svg>
                        Leer chapeta con la cámara
                    </button>
                    <form class="wd-manual" data-manual-form novalidate data-no-loader>
                        <input class="control" type="text" inputmode="text" autocomplete="off" placeholder="…o escribe la chapeta o el nombre" aria-label="Chapeta o nombre" data-manual-input>
                        <button class="button button-secondary" type="submit">Marcar</button>
                    </form>
                    <p class="wd-feedback" data-feedback role="status" aria-live="polite"></p>
                </div>

                <div class="wd-card">
                    <div class="wd-list-head">
                        <div class="wd-tabs" role="tablist">
                            <button type="button" role="tab" class="is-active" data-filter="pending">Faltan <b data-count-pending>0</b></button>
                            <button type="button" role="tab" data-filter="done">Listos <b data-count-done>0</b></button>
                        </div>
                        <input class="control wd-search" type="search" placeholder="Buscar" aria-label="Buscar en la lista" data-list-search>
                    </div>
                    <ul class="wd-list" data-animal-list></ul>
                </div>

                <div class="wd-save-bar">
                    <div class="vc-general-error" data-save-error hidden></div>
                    <button type="button" class="button button-primary wd-save" data-save>Guardar jornada</button>
                </div>
            </section>

            {{-- Cámara --}}
            <dialog class="wd-camera" data-camera aria-label="Leer chapeta">
                <div class="wd-camera-view">
                    <video data-camera-video playsinline muted></video>
                    <div class="wd-camera-guide" aria-hidden="true"><span></span></div>
                    <canvas data-camera-canvas hidden></canvas>
                </div>
                <p class="wd-camera-status" data-camera-status>Centra el número de la chapeta dentro del recuadro.</p>
                <div class="wd-camera-candidates" data-camera-candidates></div>
                <div class="wd-camera-actions">
                    <button type="button" class="button button-secondary" data-camera-close>Cerrar</button>
                    <button type="button" class="button button-primary" data-camera-read>📷 Leer</button>
                </div>
            </dialog>
        @endif
    </div>
@endsection
