@extends('layouts.app')

@section('title', 'Calculadora de dosis')

@section('content')
    @php
        $selectedMedication = $input['medication'] ?? null;
        $customKey = \App\Services\VeterinaryDoseCalculator::CUSTOM;
        $categories = \App\Services\VeterinaryDoseCalculator::CATEGORIES;
        $formatNumber = fn (float $value, int $decimals = 1): string => rtrim(rtrim(number_format($value, $decimals, ',', '.'), '0'), ',');
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow">Sanidad / Medicamentos</div>
            <h1>Calculadora de dosis</h1>
            <p class="page-subtitle">Cuánto aplicar según el peso del animal, con vía, tiempos de retiro y advertencias.</p>
        </div>
        <div class="page-actions">
            <a class="button button-secondary" href="{{ route('weights.estimate') }}"><span aria-hidden="true">📏</span> Estimar peso con cinta</a>
        </div>
    </div>

    <div class="dose-disclaimer" role="note">
        <span aria-hidden="true">⚕️</span>
        <p><strong>Referencia de etiqueta, no receta.</strong> Cada marca puede variar en concentración y retiro: lea siempre la etiqueta del producto que compró y consulte al veterinario, sobre todo con antibióticos, animales preñados o enfermos graves.</p>
    </div>

    <form class="dose-form" method="GET" action="{{ route('medications.dose') }}">
        <section class="form-panel">
            <div class="form-step">
                <span class="form-step-number" aria-hidden="true">1</span>
                <div>
                    <h2>¿A quién y cuánto pesa?</h2>
                    <p>Elija un animal para usar su último peso, o escriba el peso directamente.</p>
                </div>
            </div>
            <div class="field-grid">
                <div class="field">
                    <label for="animal_id">Animal (opcional)</label>
                    <select class="control" id="animal_id" name="animal_id" data-searchable-select data-dose-animal data-placeholder="Buscar por nombre o arete" data-allow-clear="true">
                        <option value="">Sin animal, solo el peso</option>
                        @foreach ($animals as $animalOption)
                            <option value="{{ $animalOption->id }}" data-weight="{{ $animalOption->current_weight_kg ? (float) $animalOption->current_weight_kg : '' }}" @selected($animal?->is($animalOption))>
                                {{ $animalOption->name ? $animalOption->name.' · ' : '' }}{{ $animalOption->ear_tag }}{{ $animalOption->current_weight_kg ? ' · '.number_format((float) $animalOption->current_weight_kg, 0, ',', '.').' kg' : '' }}
                            </option>
                        @endforeach
                    </select>
                    @error('animal_id')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="weight_kg">Peso (kg) *</label>
                    <div class="weigh-kg-input">
                        <input class="control" id="weight_kg" name="weight_kg" type="number" step="0.1" min="1" max="2000" inputmode="decimal" placeholder="Ej.: 350" value="{{ $weightKg ? (float) $weightKg : '' }}" data-arroba-source required>
                        <span aria-hidden="true">kg</span>
                    </div>
                    <small class="field-hint" data-arroba-hint>{{ $weightKg ? 'Equivale a '.\App\Services\WeightUnits::arrobasLabel($weightKg).' (1 @ = 12,5 kg)' : '1 arroba = 12,5 kg' }}</small>
                    @error('weight_kg')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>
            @if ($animal && ($animalState['is_lactating'] || $animalState['is_pregnant']))
                <div class="dose-animal-flags">
                    @if ($animalState['is_lactating'])<span class="dose-flag is-milk">🥛 En ordeño</span>@endif
                    @if ($animalState['is_pregnant'])<span class="dose-flag is-pregnant">🤰 Preñada</span>@endif
                </div>
            @endif
        </section>

        <section class="form-panel">
            <div class="form-step">
                <span class="form-step-number" aria-hidden="true">2</span>
                <div>
                    <h2>Elija el medicamento</h2>
                    <p>Productos comunes en el ganado. Si el suyo no está, use «Otro producto» con los datos de la etiqueta.</p>
                </div>
            </div>
            @error('medication')<span class="field-error">{{ $message }}</span>@enderror

            @foreach ($medicationsByCategory as $categoryKey => $medications)
                <fieldset class="dose-category">
                    <legend><span aria-hidden="true">{{ $categories[$categoryKey]['icon'] }}</span> {{ $categories[$categoryKey]['label'] }}</legend>
                    <div class="dose-options">
                        @foreach ($medications as $key => $medication)
                            <label class="dose-option dose-tone-{{ $categoryKey }}">
                                <input type="radio" name="medication" value="{{ $key }}" @checked($selectedMedication === $key) required>
                                <span class="dose-option-body">
                                    <strong>{{ $medication['name'] }}</strong>
                                    <small>{{ $medication['rule_of_thumb'] }}</small>
                                    @if ($medication['milk_withdrawal_hours'] === null)
                                        <em class="dose-option-warning">No usar en vacas lactando</em>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            <fieldset class="dose-category">
                <legend><span aria-hidden="true">🧪</span> Cualquier otro producto</legend>
                <div class="dose-options">
                    <label class="dose-option dose-tone-custom">
                        <input type="radio" name="medication" value="{{ $customKey }}" @checked($selectedMedication === $customKey) required>
                        <span class="dose-option-body">
                            <strong>Otro producto</strong>
                            <small>Con la concentración y la dosis de la etiqueta</small>
                        </span>
                    </label>
                </div>
                <div class="field-grid dose-custom">
                    <div class="field">
                        <label for="custom_name">Nombre del producto</label>
                        <input class="control" id="custom_name" name="custom_name" maxlength="80" placeholder="Ej.: Vitamina AD3E" value="{{ $input['custom_name'] ?? '' }}">
                    </div>
                    <div class="field">
                        <label for="concentration_mg_ml">Concentración (mg por ml)</label>
                        <input class="control" id="concentration_mg_ml" name="concentration_mg_ml" type="number" step="0.01" min="0.01" inputmode="decimal" placeholder="Ej.: 10 (un 1 % son 10 mg/ml)" value="{{ $input['concentration_mg_ml'] ?? '' }}">
                        @error('concentration_mg_ml')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="dose_mg_kg">Dosis (mg por kg de peso)</label>
                        <input class="control" id="dose_mg_kg" name="dose_mg_kg" type="number" step="0.001" min="0.001" inputmode="decimal" placeholder="Ej.: 0,2" value="{{ $input['dose_mg_kg'] ?? '' }}">
                        @error('dose_mg_kg')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </fieldset>

            <div class="form-actions">
                <button class="button button-primary" type="submit"><span aria-hidden="true">🧮</span> Calcular dosis</button>
            </div>
        </section>
    </form>

    @if ($result)
        <section class="dose-result {{ $result['blocked'] ? 'is-blocked' : '' }}" aria-live="polite" id="resultado">
            <div class="dose-result-main">
                <span class="dose-result-kicker">{{ $result['name'] }}{{ $animal ? ' · '.($animal->name ?: $animal->ear_tag) : '' }}</span>
                <strong class="dose-result-volume">{{ $formatNumber($result['volume_ml']) }} <small>ml</small></strong>
                <span class="dose-result-detail">
                    Para {{ $formatNumber($result['weight_kg']) }} kg ({{ \App\Services\WeightUnits::arrobasLabel($result['weight_kg']) }})
                    @if ($result['sites'] > 1)
                        · {{ $result['sites'] }} sitios de {{ $formatNumber($result['ml_per_site']) }} ml
                    @endif
                </span>
                <code class="dose-formula">{{ $formatNumber($result['weight_kg']) }} kg × {{ $formatNumber($result['dose_mg_kg'], 3) }} mg/kg ÷ {{ $formatNumber($result['concentration_mg_ml'], 2) }} mg/ml = {{ $formatNumber($result['volume_ml']) }} ml</code>
            </div>

            @if ($result['alerts'])
                <ul class="dose-alerts">
                    @foreach ($result['alerts'] as $alert)
                        <li>{{ $alert }}</li>
                    @endforeach
                </ul>
            @endif

            <dl class="dose-facts">
                @if ($result['route'])<div><dt>Vía</dt><dd>{{ $result['route'] }}</dd></div>@endif
                @if ($result['rule_of_thumb'])<div><dt>Regla práctica</dt><dd>{{ $result['rule_of_thumb'] }}</dd></div>@endif
                <div>
                    <dt>Retiro de carne</dt>
                    <dd>{{ $result['meat_withdrawal_days'] !== null ? $result['meat_withdrawal_days'].' días · hasta '.$result['meat_withdrawal_until']->translatedFormat('d M Y') : 'Según etiqueta' }}</dd>
                </div>
                <div>
                    <dt>Retiro de leche</dt>
                    <dd>
                        @if ($result['forbidden_in_lactation'])
                            <span class="dose-no-milk">No usar en vacas lactando</span>
                        @elseif ($result['milk_withdrawal_hours'] !== null)
                            {{ $calculator->hoursLabel($result['milk_withdrawal_hours']) }} · hasta {{ $result['milk_withdrawal_until']->translatedFormat('d M Y, h:i a') }}
                        @else
                            Según etiqueta
                        @endif
                    </dd>
                </div>
                @if ($result['uses'])<div class="dose-facts-wide"><dt>Para qué sirve</dt><dd>{{ $result['uses'] }}</dd></div>@endif
            </dl>

            @if ($result['warnings'])
                <ul class="dose-warnings">
                    @foreach ($result['warnings'] as $warning)
                        <li>{{ $warning }}</li>
                    @endforeach
                </ul>
            @endif

            @if ($animal && ! $result['blocked'])
                @can('animals.update')
                    <form class="dose-log" method="POST" action="{{ route('animals.events.store', $animal) }}">
                        @csrf
                        <input type="hidden" name="event_type" value="{{ $result['category'] === 'parasites' ? 'deworming' : 'treatment' }}">
                        <input type="hidden" name="event_date" value="{{ today()->toDateString() }}">
                        <input type="hidden" name="title" value="{{ \Illuminate\Support\Str::limit($result['name'].' · '.$formatNumber($result['volume_ml']).' ml', 150, '') }}">
                        <input type="hidden" name="description" value="Dosis calculada para {{ $formatNumber($result['weight_kg']) }} kg.{{ $result['route'] ? ' Vía: '.$result['route'].'.' : '' }}{{ $result['meat_withdrawal_until'] ? ' Retiro de carne hasta '.$result['meat_withdrawal_until']->format('d/m/Y').'.' : '' }}{{ $result['milk_withdrawal_until'] ? ' Retiro de leche hasta '.$result['milk_withdrawal_until']->format('d/m/Y H:i').'.' : '' }}">
                        @if ($result['meat_withdrawal_until'])
                            <input type="hidden" name="due_date" value="{{ $result['meat_withdrawal_until']->toDateString() }}">
                        @endif
                        <button class="button button-primary" type="submit"><span aria-hidden="true">📝</span> Registrar aplicación en la bitácora</button>
                    </form>
                @endcan
            @endif
        </section>
    @endif
@endsection
