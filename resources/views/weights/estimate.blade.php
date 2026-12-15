@extends('layouts.app')

@section('title', 'Estimador de peso bovino')

@section('content')
    @php
        $girthValue = old('heart_girth_cm', $measurements['heart_girth_cm'] ?? '');
        $lengthValue = old('body_length_cm', $measurements['body_length_cm'] ?? '');
        $canRegisterWeight = $animals->isNotEmpty() && auth()->user()->can('weights.create') && auth()->user()->hasModule('weights');
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('weights.index') }}">Pesajes y crecimiento</a> / Estimador</div>
            <h1>Estimador de peso bovino</h1>
            <p class="page-subtitle">Obtén una referencia aproximada con las medidas de una cinta métrica.</p>
        </div>
    </div>

    <div class="wx-est" data-weight-estimator data-divisor="{{ \App\Http\Controllers\WeightController::TAPE_ESTIMATE_DIVISOR }}" data-active="">
        <section class="wx-est-stage" aria-label="Guía de medidas sobre un toro Gyr">
            <header class="wx-est-stage-head">
                <span class="wx-est-chip"><i></i> Vista lateral · Toro Gyr</span>
                <span class="wx-est-legend">
                    <span class="is-girth"><i></i> Perímetro torácico</span>
                    <span class="is-length"><i></i> Largo corporal</span>
                </span>
            </header>

            <figure class="wx-est-figure">
                <svg class="wx-est-svg" viewBox="0 0 600 450" role="img" aria-labelledby="wx-est-title">
                    <title id="wx-est-title">Toro Gyr de perfil con las líneas de medición del perímetro torácico y el largo corporal</title>
                    <defs>
                        <linearGradient id="wxVeil" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0" stop-color="#0d2219" stop-opacity=".45"/>
                            <stop offset=".22" stop-color="#0d2219" stop-opacity="0"/>
                            <stop offset=".78" stop-color="#0d2219" stop-opacity="0"/>
                            <stop offset="1" stop-color="#0d2219" stop-opacity=".55"/>
                        </linearGradient>
                        <marker id="wxArrow" viewBox="0 0 10 10" refX="5" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                            <path d="M0 1L9 5L0 9Z" fill="var(--wx-length)"/>
                        </marker>
                    </defs>

                    <image href="{{ asset('images/estimator/toro-gyr-perfil.jpg') }}" width="600" height="450" preserveAspectRatio="xMidYMid slice"/>
                    <rect width="600" height="450" fill="url(#wxVeil)"/>

                    {{-- Guía: perímetro torácico, justo detrás de las patas delanteras --}}
                    <g class="wx-est-girth" data-guide="girth">
                        <ellipse cx="322" cy="190" rx="20" ry="108" class="wx-est-girth-back"/>
                        <path d="M322 82a20 108 0 0 1 0 216" class="wx-est-girth-front" pathLength="100" data-draw/>
                        <circle cx="322" cy="82" r="5" class="wx-est-dot"/>
                        <circle cx="322" cy="298" r="5" class="wx-est-dot"/>
                    </g>

                    {{-- Guía: largo corporal (punta del hombro → isquion) --}}
                    <g class="wx-est-length" data-guide="length">
                        <line x1="436" y1="244" x2="436" y2="40" class="wx-est-ext"/>
                        <line x1="50" y1="186" x2="50" y2="40" class="wx-est-ext"/>
                        <line x1="50" y1="40" x2="436" y2="40" class="wx-est-dim" marker-start="url(#wxArrow)" marker-end="url(#wxArrow)"/>
                        <line x1="436" y1="244" x2="50" y2="186" class="wx-est-axis" pathLength="100" data-draw/>
                        <circle cx="436" cy="244" r="6" class="wx-est-dot"/>
                        <circle cx="50" cy="186" r="6" class="wx-est-dot"/>
                    </g>

                    <g class="wx-est-tag is-length" transform="translate(243 40)">
                        <rect x="-60" y="-15" width="120" height="30" rx="15"/>
                        <text y="5" text-anchor="middle" data-label="length">— cm</text>
                    </g>
                    <g class="wx-est-tag is-girth" transform="translate(322 326)">
                        <rect x="-60" y="-15" width="120" height="30" rx="15"/>
                        <text y="5" text-anchor="middle" data-label="girth">— cm</text>
                    </g>
                    <text x="470" y="276" class="wx-est-note" text-anchor="middle">Punta del hombro</text>
                    <text x="62" y="214" class="wx-est-note" text-anchor="start">Isquion</text>
                </svg>
                <figcaption class="wx-est-credit">Foto: Maysa apoiogenetica · <a href="https://commons.wikimedia.org/wiki/File:BIG_FIV_CAL.jpg" target="_blank" rel="noopener">Wikimedia Commons</a> · <a href="https://creativecommons.org/licenses/by-sa/3.0/deed.es" target="_blank" rel="noopener">CC BY-SA 3.0</a></figcaption>
            </figure>

            <ol class="wx-est-steps">
                <li class="is-girth"><strong>Perímetro torácico</strong> Pasa la cinta justo detrás de las patas delanteras y por detrás de la giba, ajustada sin apretar.</li>
                <li class="is-length"><strong>Largo corporal</strong> Desde la punta del hombro hasta el isquion (punta de la nalga), con el animal parado derecho.</li>
            </ol>
        </section>

        <section class="wx-est-panel form-panel">
            <form method="POST" action="{{ route('weights.estimate.calculate') }}" data-loading-message="Calculando…">
                @csrf
                <div class="field wx-est-animal">
                    <label for="animal_id">Animal (opcional)</label>
                    @if ($animals->isEmpty())
                        <small class="field-hint">No hay bovinos activos en tu inventario. Puedes calcular el peso sin elegir un animal.</small>
                    @else
                        <select class="control" id="animal_id" name="animal_id" data-tape-animal data-searchable-select data-allow-clear="true" data-placeholder="Buscar por nombre o arete">
                            <option value="">Sin animal, solo calcular</option>
                            @foreach ($animals as $animal)
                                <option value="{{ $animal->id }}" data-name="{{ $animal->name ?: $animal->ear_tag }}" data-weight="{{ $animal->current_weight_kg ? (float) $animal->current_weight_kg : '' }}" data-weighed-at="{{ $animal->last_weighed_at?->format('d/m/Y') }}" @selected((string) old('animal_id', $selectedAnimal?->id) === (string) $animal->id)>
                                    {{ $animal->name ? $animal->name.' · ' : '' }}{{ $animal->ear_tag }}{{ $animal->farm ? ' · '.$animal->farm->name : '' }}
                                </option>
                            @endforeach
                        </select>
                        <small class="field-hint">{{ $canRegisterWeight ? 'Elige uno de tus bovinos para comparar con su último peso y registrar el resultado.' : 'Elige uno de tus bovinos para comparar con su último peso.' }}</small>
                        <p class="wx-est-animal-last" data-tape-last hidden></p>
                    @endif
                    @error('animal_id')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="wx-est-measure is-girth" data-measure="girth">
                    <div class="wx-est-measure-head">
                        <label for="heart_girth_cm"><i></i> Perímetro torácico (cm) *</label>
                        <span class="wx-est-measure-unit" data-meters="girth"></span>
                    </div>
                    <input class="control" id="heart_girth_cm" name="heart_girth_cm" type="number" step="0.1" min="50" max="350" inputmode="decimal" placeholder="Ej.: 180" value="{{ $girthValue }}" required>
                    <input class="wx-est-range" type="range" min="80" max="280" step="1" value="{{ is_numeric($girthValue) ? $girthValue : 180 }}" aria-label="Ajustar perímetro torácico" data-range="girth">
                    <div class="wx-est-scale"><span>80</span><span>180</span><span>280 cm</span></div>
                    @error('heart_girth_cm')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="wx-est-measure is-length" data-measure="length">
                    <div class="wx-est-measure-head">
                        <label for="body_length_cm"><i></i> Largo corporal (cm) *</label>
                        <span class="wx-est-measure-unit" data-meters="length"></span>
                    </div>
                    <input class="control" id="body_length_cm" name="body_length_cm" type="number" step="0.1" min="50" max="350" inputmode="decimal" placeholder="Ej.: 150" value="{{ $lengthValue }}" required>
                    <input class="wx-est-range" type="range" min="70" max="240" step="1" value="{{ is_numeric($lengthValue) ? $lengthValue : 150 }}" aria-label="Ajustar largo corporal" data-range="length">
                    <div class="wx-est-scale"><span>70</span><span>150</span><span>240 cm</span></div>
                    @error('body_length_cm')<span class="field-error">{{ $message }}</span>@enderror
                </div>

                <div class="wx-est-live" aria-live="polite">
                    <svg class="wx-est-gauge" viewBox="0 0 200 116" aria-hidden="true">
                        <path d="M18 104a82 82 0 0 1 164 0" class="wx-est-gauge-track"/>
                        <path d="M18 104a82 82 0 0 1 164 0" class="wx-est-gauge-fill" pathLength="100" data-gauge/>
                        <text x="18" y="114" text-anchor="middle">0</text>
                        <text x="182" y="114" text-anchor="middle">1.000</text>
                    </svg>
                    <div class="wx-est-live-value">
                        <span class="wx-est-live-label">Peso estimado en vivo</span>
                        <strong><span data-live-kg>—</span> <small>kg</small></strong>
                        <span class="wx-est-live-meta"><span data-live-arrobas>— @</span> · <span data-live-range>rango ±8 %</span></span>
                    </div>
                </div>

                @if ($canRegisterWeight)
                    {{-- Estos campos pertenecen al formulario «tape-weighing», que guarda el pesaje sin pasar por el cálculo. --}}
                    <p class="wx-est-save-hint" data-tape-save-hint hidden>¿Quieres guardar este peso? <button type="button" data-tape-choose>Elige el animal</button> y lo registras aquí mismo.</p>
                    <section class="wx-est-save" data-tape-save aria-labelledby="tape-save-title" @if (! $errors->hasAny(['event_date', 'weight_kg'])) hidden @endif>
                        <h3 id="tape-save-title">Registrar peso de <span data-tape-save-name>este animal</span></h3>
                        <div class="wx-est-save-fields">
                            <div class="field">
                                <label for="tape_event_date">Día del pesaje *</label>
                                <input class="control" id="tape_event_date" name="event_date" type="date" form="tape-weighing" max="{{ today()->toDateString() }}" value="{{ old('event_date', today()->toDateString()) }}" required>
                            </div>
                            <div class="field">
                                <span class="wx-est-save-label">Peso estimado</span>
                                <output class="wx-est-save-weight" data-tape-save-weight>—</output>
                            </div>
                        </div>
                        @error('event_date')<span class="field-error">{{ $message }}</span>@enderror
                        @error('weight_kg')<span class="field-error">{{ $message }}</span>@enderror
                        <button class="button button-primary" type="submit" form="tape-weighing">Registrar peso</button>
                        <small class="field-hint">Queda en el historial del animal con la nota de que fue estimado con cinta.</small>
                    </section>
                @endif

                <div class="form-actions">
                    <a class="button button-secondary" href="{{ route('weights.index') }}">Volver a pesajes</a>
                    <button class="button button-primary" type="submit">Calcular estimado</button>
                </div>
            </form>

            @if ($canRegisterWeight)
                <form method="POST" action="{{ route('weights.store') }}" id="tape-weighing" data-offline-form="weight">
                    @csrf
                    <input type="hidden" name="animal_id">
                    <input type="hidden" name="weight_kg">
                    <input type="hidden" name="description">
                    <input type="hidden" name="heart_girth_cm">
                    <input type="hidden" name="body_length_cm">
                </form>
            @endif

            @if ($estimatedWeightKg !== null)
                <section class="import-report wx-est-result" aria-live="polite">
                    <h2>{{ number_format($estimatedWeightKg, 0, ',', '.') }} kg <x-arrobas :kg="$estimatedWeightKg" /></h2>
                    <p><a href="{{ route('medications.dose', array_filter(['animal_id' => $selectedAnimal?->id, 'weight_kg' => $estimatedWeightKg])) }}">Calcular una dosis con este peso →</a></p>
                    <p>Estimación calculada con perímetro torácico de {{ number_format((float) $measurements['heart_girth_cm'], 1, ',', '.') }} cm y largo corporal de {{ number_format((float) $measurements['body_length_cm'], 1, ',', '.') }} cm.</p>
                    <p>Es una referencia, no sustituye el pesaje en báscula. La raza, condición corporal, llenado digestivo y estado de gestación pueden cambiar el resultado. {{ $canRegisterWeight ? 'Solo se guarda en el historial si pulsas «Registrar peso».' : 'Este cálculo no se guarda en el historial como un pesaje medido.' }}</p>
                </section>
            @endif
        </section>
    </div>

    <section class="pw" data-photo-estimator data-divisor="{{ \App\Http\Controllers\WeightController::TAPE_ESTIMATE_DIVISOR }}" aria-labelledby="pw-title">
        <header class="pw-head">
            <div>
                <span class="eyebrow">Sin cinta a la mano</span>
                <h2 id="pw-title">📸 Estimar con una foto</h2>
                <p>Toma una foto del animal de perfil con un objeto de medida conocida al lado (una vara de 1 metro, la manga, una puerta), o sube una que ya tengas. Marca 6 puntos y calculamos las medidas. La foto se procesa en tu equipo y no se sube a ningún lado.</p>
            </div>
            <div class="pw-pick-actions">
                <label class="button button-primary pw-pick">
                    <input type="file" accept="image/*" capture="environment" data-photo-input hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg>
                    Tomar foto
                </label>
                <label class="button button-secondary pw-pick">
                    <input type="file" accept="image/jpeg,image/png,image/webp,image/heic,image/heif" data-photo-input hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 16V4m0 0-4 4m4-4 4 4"/><path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3"/></svg>
                    Subir una foto
                </label>
            </div>
        </header>

        <div class="pw-drop" data-photo-drop>
            <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="m21 16-5-5-9 9"/></svg>
            <p><strong>Arrastra aquí la foto del animal</strong> o usa los botones de arriba.</p>
            <small>JPG, PNG, WEBP o HEIC. Sirve una foto del celular o de la galería.</small>
        </div>

        <div class="pw-body" data-photo-body hidden>
            <div class="pw-stage">
                <div class="pw-canvas" data-photo-stage>
                    <img alt="Foto del animal para estimar el peso" data-photo-image>
                    <svg data-photo-overlay aria-hidden="true"></svg>
                </div>
                <p class="pw-tip">Toca la foto para poner cada punto; arrástralos para ajustarlos. Usa dos dedos para hacer zoom en el celular.</p>
            </div>

            <div class="pw-panel">
                <ol class="pw-steps" data-photo-steps>
                    <li data-step="ref" class="is-ref"><strong>1. Referencia</strong> Toca los dos extremos del objeto de medida conocida.</li>
                    <li data-step="length" class="is-length"><strong>2. Largo corporal</strong> Punta del hombro y punta de la nalga (isquion).</li>
                    <li data-step="depth" class="is-depth"><strong>3. Profundidad del pecho</strong> Lomo detrás de la cruz y el piso del pecho, justo detrás de las patas delanteras.</li>
                </ol>

                <div class="pw-fields">
                    <div class="field">
                        <label for="pw-ref">Medida de la referencia *</label>
                        <span class="vc-input-suffix"><input class="control" id="pw-ref" type="number" inputmode="decimal" min="20" max="500" step="0.5" value="100" data-photo-ref><b>cm</b></span>
                    </div>
                    <div class="field">
                        <label for="pw-condition">Condición corporal</label>
                        <select class="control" id="pw-condition" data-photo-condition data-no-select2>
                            <option value="2.55">Flaca</option>
                            <option value="2.7" selected>Normal</option>
                            <option value="2.85">Gorda / preñez avanzada</option>
                        </select>
                    </div>
                </div>

                <div class="pw-result" aria-live="polite">
                    <dl>
                        <div><dt>Largo corporal</dt><dd data-photo-length>—</dd></div>
                        <div><dt>Profundidad del pecho</dt><dd data-photo-depth>—</dd></div>
                        <div><dt>Perímetro torácico estimado</dt><dd data-photo-girth>—</dd></div>
                    </dl>
                    <p class="pw-weight"><span>Peso aproximado</span><strong data-photo-weight>—</strong><small data-photo-range></small></p>
                    <p class="pw-warning" data-photo-warning hidden></p>
                </div>

                <div class="pw-actions">
                    <button type="button" class="button button-secondary" data-photo-undo>Deshacer punto</button>
                    <button type="button" class="button button-secondary" data-photo-reset>Empezar de nuevo</button>
                    <button type="button" class="button button-primary" data-photo-use disabled>Usar estas medidas ↑</button>
                </div>
                <p class="pw-disclaimer">La foto da una referencia menos exacta que la cinta (±15 %): el animal debe estar de lado y derecho, y la referencia junto a él, a la misma distancia de la cámara.</p>
            </div>
        </div>
    </section>

    <script>
        (() => {
            const root = document.querySelector('[data-weight-estimator]');
            if (!root) return;

            const divisor = Number(root.dataset.divisor) || 10840;
            const gauge = root.querySelector('[data-gauge]');
            const fields = {
                girth: { input: root.querySelector('#heart_girth_cm') },
                length: { input: root.querySelector('#body_length_cm') },
            };

            /** Resalta la guía de la medida que cambió, como si se tendiera la cinta otra vez. */
            const pulse = (key) => {
                const guide = root.querySelector(`[data-guide="${key}"]`);
                guide.classList.remove('is-pulse');
                void guide.getBoundingClientRect();
                guide.classList.add('is-pulse');
            };
            const number = (value, digits = 0) => value.toLocaleString('es-CO', { minimumFractionDigits: digits, maximumFractionDigits: digits });
            const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

            /** Acepta coma decimal y metros (1,80 → 180 cm), igual que el servidor. */
            const centimeters = (raw) => {
                const value = Number(String(raw ?? '').trim().replace(',', '.'));
                if (!Number.isFinite(value) || value <= 0) return null;
                return value >= 0.5 && value <= 3.5 ? value * 100 : value;
            };

            const animalSelect = root.querySelector('[data-tape-animal]');
            const lastWeight = root.querySelector('[data-tape-last]');

            /** Último peso registrado del animal elegido y su diferencia con el estimado. */
            const renderAnimal = (kg) => {
                if (!animalSelect) return;
                const option = animalSelect.selectedOptions[0];
                lastWeight.hidden = !option?.value;
                if (lastWeight.hidden) return;

                const last = Number(option.dataset.weight);
                if (!last) {
                    lastWeight.textContent = 'Este animal todavía no tiene un peso registrado.';
                    return;
                }
                const difference = kg ? Math.round(kg - last) : null;
                lastWeight.textContent = `Último peso: ${number(last, last % 1 ? 1 : 0)} kg${option.dataset.weighedAt ? ` (${option.dataset.weighedAt})` : ''}${difference === null ? '' : ` · Diferencia: ${difference > 0 ? '+' : ''}${number(difference)} kg`}`;
            };

            const saveForm = document.getElementById('tape-weighing');
            const savePanel = root.querySelector('[data-tape-save]');
            const saveHint = root.querySelector('[data-tape-save-hint]');

            /** Con animal y medidas válidas, deja listo el pesaje para guardarlo con un toque. */
            const renderSave = (kg, girth, length) => {
                if (!saveForm) return;
                const option = animalSelect.selectedOptions[0];
                const hasAnimal = Boolean(option?.value);
                savePanel.hidden = !kg || !hasAnimal;
                saveHint.hidden = !kg || hasAnimal;

                const values = kg && hasAnimal ? {
                    animal_id: option.value,
                    weight_kg: kg,
                    description: `Peso estimado con cinta: perímetro torácico ${number(girth, 1)} cm, largo corporal ${number(length, 1)} cm.`,
                    heart_girth_cm: girth,
                    body_length_cm: length,
                } : {};
                ['animal_id', 'weight_kg', 'description', 'heart_girth_cm', 'body_length_cm'].forEach((name) => {
                    saveForm.querySelector(`[name="${name}"]`).value = values[name] ?? '';
                });
                if (savePanel.hidden) return;

                saveForm.dataset.offlineAnimalLabel = option.textContent.trim();
                savePanel.querySelector('[data-tape-save-name]').textContent = option.dataset.name;
                savePanel.querySelector('[data-tape-save-weight]').textContent = `${number(kg)} kg · ${number(kg / 12.5, 1)} @`;
            };

            const render = () => {
                const girth = centimeters(fields.girth.input.value);
                const length = centimeters(fields.length.input.value);

                ['girth', 'length'].forEach((key) => {
                    const value = key === 'girth' ? girth : length;
                    root.querySelector(`[data-label="${key}"]`).textContent = value ? `${number(value, value % 1 ? 1 : 0)} cm` : '— cm';
                    root.querySelector(`[data-meters="${key}"]`).textContent = value ? `${number(value / 100, 2)} m` : '';
                    const range = root.querySelector(`[data-range="${key}"]`);
                    if (value && document.activeElement !== range) range.value = value;
                });


                const valid = girth >= 50 && girth <= 350 && length >= 50 && length <= 350;
                const kg = valid ? Math.round((girth * girth * length) / divisor) : null;
                root.querySelector('[data-live-kg]').textContent = kg ? number(kg) : '—';
                root.querySelector('[data-live-arrobas]').textContent = kg ? `${number(kg / 12.5, 1)} @` : '— @';
                root.querySelector('[data-live-range]').textContent = kg ? `${number(kg * 0.92)}–${number(kg * 1.08)} kg` : 'rango ±8 %';
                gauge.style.strokeDashoffset = String(100 - clamp(kg ? kg / 10 : 0, 0, 100));
                root.classList.toggle('has-value', Boolean(kg));
                renderAnimal(kg);
                renderSave(kg, girth, length);
            };

            const activate = (key) => { root.dataset.active = key; };

            Object.entries(fields).forEach(([key, field]) => {
                const range = root.querySelector(`[data-range="${key}"]`);
                field.input.addEventListener('input', () => { render(); pulse(key); });
                range.addEventListener('input', () => { field.input.value = range.value; render(); pulse(key); });
                [field.input, range].forEach((element) => {
                    element.addEventListener('focus', () => activate(key));
                    element.addEventListener('pointerenter', () => activate(key));
                    element.addEventListener('blur', () => activate(''));
                });
            });

            root.querySelectorAll('[data-measure]').forEach((card) => {
                card.addEventListener('pointerenter', () => activate(card.dataset.measure));
                card.addEventListener('pointerleave', () => { if (!card.contains(document.activeElement)) activate(''); });
            });

            root.querySelector('[data-tape-choose]')?.addEventListener('click', () => {
                animalSelect.closest('.field').scrollIntoView({ block: 'center', behavior: 'smooth' });
                animalSelect.dispatchEvent(new CustomEvent('open-animal-picker'));
            });
            // Sin señal, el pesaje queda en el dispositivo y el formulario se reinicia: se limpia para pesar el siguiente.
            saveForm?.addEventListener('reset', () => {
                Object.values(fields).forEach((field) => { field.input.value = ''; });
                animalSelect.value = '';
                animalSelect.dispatchEvent(new Event('change', { bubbles: true }));
            });
            ['change', 'animal-picked'].forEach((name) => animalSelect?.addEventListener(name, render));
            render();
        })();
    </script>
@endsection
