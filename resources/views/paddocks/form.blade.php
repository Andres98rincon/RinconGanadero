@extends('layouts.app')

@php($isEditing = isset($paddock))

@section('title', $isEditing ? 'Editar potrero' : 'Registrar potrero')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('paddocks.index') }}">Potreros</a> / {{ $isEditing ? 'Editar' : 'Nuevo registro' }}</div>
            <h1>{{ $isEditing ? 'Editar potrero' : 'Registrar potrero' }}</h1>
            <p class="page-subtitle">Cada potrero pertenece a una finca y puede tener área y capacidad registradas.</p>
        </div>
    </div>

    <section class="form-panel">
        <form method="POST" action="{{ $isEditing ? route('paddocks.update', $paddock) : route('paddocks.store') }}">
            @csrf
            @if ($isEditing)
                @method('PUT')
            @endif
            <div class="field-grid">
                <div class="field">
                    <label for="farm_id">Finca *</label>
                    <select class="control" id="farm_id" name="farm_id" required>
                        <option value="">Selecciona la finca</option>
                        @foreach ($farms as $farm)
                            <option value="{{ $farm->id }}" @selected((string) old('farm_id', $paddock->farm_id ?? $selectedFarmId ?? '') === (string) $farm->id)>{{ $farm->code }} · {{ $farm->name }}</option>
                        @endforeach
                    </select>
                    @error('farm_id')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="code">Código del potrero *</label>
                    <input class="control" id="code" name="code" value="{{ old('code', $paddock->code ?? '') }}" maxlength="40" required>
                    @error('code')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="name">Nombre *</label>
                    <input class="control" id="name" name="name" value="{{ old('name', $paddock->name ?? '') }}" maxlength="120" required>
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                @php($areaHectares = old('area_hectares', $paddock->area_hectares ?? ''))
                <div class="field">
                    <label for="area_square_meters">Área (metros cuadrados)</label>
                    <input class="control" id="area_square_meters" type="number" step="1" min="0" inputmode="numeric" value="{{ is_numeric($areaHectares) ? round((float) $areaHectares * 10000) : '' }}" data-area-square-meters aria-describedby="area-conversion-hint">
                    <span class="field-hint" id="area-conversion-hint">Escribe los m² y se convierten a hectáreas (1 ha = 10.000 m²).</span>
                </div>
                <div class="field">
                    <label for="area_hectares">Área (hectáreas)</label>
                    <input class="control" id="area_hectares" name="area_hectares" type="number" step="0.01" min="0" value="{{ $areaHectares }}" data-area-hectares>
                    @error('area_hectares')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="capacity">Capacidad de animales</label>
                    <input class="control" id="capacity" name="capacity" type="number" min="1" value="{{ old('capacity', $paddock->capacity ?? '') }}">
                    @error('capacity')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field field-full field-section-title">
                    <strong>Rotación y mantenimiento</strong>
                    <span class="field-hint">Los días de pastoreo y de descanso se cuentan solos cuando entran o salen los animales.</span>
                </div>
                <div class="field">
                    <label for="max_occupation_days">Días máximos de pastoreo</label>
                    <input class="control" id="max_occupation_days" name="max_occupation_days" type="number" min="1" max="365" value="{{ old('max_occupation_days', $paddock->max_occupation_days ?? '') }}" placeholder="{{ \App\Models\Paddock::DEFAULT_OCCUPATION_DAYS }}">
                    <span class="field-hint">Si lo dejas vacío se usan {{ \App\Models\Paddock::DEFAULT_OCCUPATION_DAYS }} días.</span>
                    @error('max_occupation_days')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="rest_days_target">Días de descanso del pasto</label>
                    <input class="control" id="rest_days_target" name="rest_days_target" type="number" min="1" max="365" value="{{ old('rest_days_target', $paddock->rest_days_target ?? '') }}" placeholder="{{ \App\Models\Paddock::DEFAULT_REST_DAYS }}">
                    <span class="field-hint">Si lo dejas vacío se usan {{ \App\Models\Paddock::DEFAULT_REST_DAYS }} días.</span>
                    @error('rest_days_target')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="last_fertilized_at">Última fertilización</label>
                    <input class="control" id="last_fertilized_at" name="last_fertilized_at" type="date" max="{{ now()->toDateString() }}" value="{{ old('last_fertilized_at', $paddock?->last_fertilized_at?->toDateString()) }}">
                    @error('last_fertilized_at')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="last_fumigated_at">Última fumigación</label>
                    <input class="control" id="last_fumigated_at" name="last_fumigated_at" type="date" max="{{ now()->toDateString() }}" value="{{ old('last_fumigated_at', $paddock?->last_fumigated_at?->toDateString()) }}">
                    @error('last_fumigated_at')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                @php($mapFarm = $farms->firstWhere('id', (int) old('farm_id', $paddock->farm_id ?? $selectedFarmId ?? 0)) ?? $farms->first(fn ($farm) => $farm->hasCoordinates()))
                <div class="field">
                    <label for="latitude">Latitud</label>
                    <input class="control" id="latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" value="{{ old('latitude', $paddock->latitude ?? '') }}" data-paddock-latitude>
                    @error('latitude')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="longitude">Longitud</label>
                    <input class="control" id="longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" value="{{ old('longitude', $paddock->longitude ?? '') }}" data-paddock-longitude>
                    @error('longitude')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field field-full">
                    <label>Ubicación del potrero en el mapa</label>
                    <div class="farm-map farm-map-picker" data-farm-map data-map-mode="picker" data-pin-type="paddock" data-lat-input="[data-paddock-latitude]" data-lng-input="[data-paddock-longitude]"
                        @if ($mapFarm?->hasCoordinates()) data-lat="{{ $mapFarm->latitude }}" data-lng="{{ $mapFarm->longitude }}" data-zoom="15" data-map-features="{{ json_encode([['type' => 'farm', 'name' => $mapFarm->name, 'detail' => 'Sede de la finca', 'lat' => (float) $mapFarm->latitude, 'lng' => (float) $mapFarm->longitude]]) }}" @else data-default-lat="4.5709" data-default-lng="-74.2973" @endif
                        aria-label="Mapa para ubicar el potrero"></div>
                    <span class="field-hint">Haz clic en el centro del potrero o arrastra el marcador. Es opcional y sirve para verlo en el mapa de la finca.</span>
                </div>
                <div class="field">
                    <label for="status">Estado *</label>
                    <select class="control" id="status" name="status" required>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected(old('status', $paddock->status ?? 'active') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('status')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field field-full">
                    <label for="notes">Notas</label>
                    <textarea class="control" id="notes" name="notes" maxlength="10000">{{ old('notes', $paddock->notes ?? '') }}</textarea>
                    @error('notes')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>
            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('paddocks.index', ['farm_id' => $selectedFarmId]) }}">Cancelar</a>
                <button class="button button-primary" type="submit">{{ $isEditing ? 'Guardar cambios' : 'Registrar potrero' }}</button>
            </div>
        </form>
    </section>
@endsection
