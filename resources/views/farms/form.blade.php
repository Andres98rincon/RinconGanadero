@extends('layouts.app')

@php($isEditing = isset($farm) && $farm !== null)

@section('title', $isEditing ? 'Editar finca' : 'Registrar finca')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('farms.index') }}">Fincas</a> / {{ $isEditing ? 'Editar' : 'Nuevo registro' }}</div>
            <h1>{{ $isEditing ? 'Editar finca' : 'Registrar finca' }}</h1>
            <p class="page-subtitle">Registra la ubicación y los datos operativos para organizar los animales.</p>
        </div>
    </div>

    <form method="POST" action="{{ $isEditing ? route('farms.update', $farm) : route('farms.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <div class="form-layout">
            <div class="form-panel">
                <div class="section-heading">
                    <h2>Identificación y ubicación</h2>
                    <p>El código distingue la finca; la ubicación y extensión ayudan a planificar el manejo.</p>
                </div>
                <div class="field-grid">
                    <div class="field">
                        <label for="code">Código de finca *</label>
                        <input class="control" id="code" name="code" value="{{ old('code', $farm->code ?? '') }}" maxlength="30" required>
                        @error('code')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="name">Nombre de la finca *</label>
                        <input class="control" id="name" name="name" value="{{ old('name', $farm->name ?? '') }}" maxlength="150" required>
                        @error('name')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="address">Dirección o referencia</label>
                        <input class="control" id="address" name="address" value="{{ old('address', $farm->address ?? '') }}" maxlength="255">
                        @error('address')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    @php($currentProvince = (string) old('province', $farm->province ?? ''))
                    @php($currentMunicipality = (string) old('municipality', $farm->municipality ?? ''))
                    @php($currentDepartment = $departments->firstWhere('name', $currentProvince))
                    @php($isLegacyProvince = $currentProvince !== '' && ! $currentDepartment)
                    @php($isLegacyMunicipality = $currentMunicipality !== '' && ! ($currentDepartment?->municipalities->contains('name', $currentMunicipality) ?? false))
                    <div class="field">
                        <label for="province">Departamento</label>
                        <select class="control" id="province" name="province" data-searchable-select data-placeholder="Selecciona el departamento">
                            <option value="">Selecciona el departamento</option>
                            @if ($isLegacyProvince)
                                <option value="{{ $currentProvince }}" selected>{{ $currentProvince }} (registrado antes)</option>
                            @endif
                            @foreach ($departments as $department)
                                <option value="{{ $department->name }}" @selected($currentProvince === $department->name)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                        @error('province')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="municipality">Municipio</label>
                        <select class="control" id="municipality" name="municipality" data-depends-on="#province" data-empty-text="Primero selecciona el departamento" data-searchable-select data-placeholder="Selecciona el municipio">
                            <option value="">Selecciona el municipio</option>
                            @if ($isLegacyMunicipality)
                                <option value="{{ $currentMunicipality }}" data-parent="{{ $currentProvince }}" selected>{{ $currentMunicipality }} (registrado antes)</option>
                            @endif
                            @foreach ($departments as $department)
                                @foreach ($department->municipalities as $municipality)
                                    <option value="{{ $municipality->name }}" data-parent="{{ $department->name }}" @selected($currentProvince === $department->name && $currentMunicipality === $municipality->name)>{{ $municipality->name }}</option>
                                @endforeach
                            @endforeach
                        </select>
                        @error('municipality')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="latitude">Latitud</label>
                        <input class="control" id="latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" value="{{ old('latitude', $farm->latitude ?? '') }}" data-farm-latitude>
                        @error('latitude')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="longitude">Longitud</label>
                        <input class="control" id="longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" value="{{ old('longitude', $farm->longitude ?? '') }}" data-farm-longitude>
                        @error('longitude')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field field-full geo-search" id="ubicacion" data-geo-search data-geo-url="{{ route('geocoding.search') }}" data-geo-map="#farm-location-map">
                        <label for="geo-search-query">Buscar la dirección en el mapa</label>
                        <div class="geo-search-row">
                            <input class="control" id="geo-search-query" type="search" maxlength="200" autocomplete="off" placeholder="Ej. vereda El Carmen, Montería, Córdoba" data-geo-query>
                            <button class="button button-secondary" type="button" data-geo-submit>Buscar</button>
                        </div>
                        <small class="field-hint" data-geo-status role="status">Si lo dejas vacío, buscamos con la dirección, el municipio y el departamento de la finca.</small>
                        <ul class="geo-search-results" data-geo-results hidden></ul>
                    </div>
                    <div class="field field-full">
                        <label>Selecciona la ubicación en el mapa</label>
                        <div class="farm-map farm-map-picker" id="farm-location-map" data-farm-map data-map-mode="picker" data-default-lat="4.5709" data-default-lng="-74.2973" aria-label="Mapa para seleccionar la ubicación de la finca"></div>
                        <small class="field-hint">Haz clic en el mapa, arrastra el marcador o escribe las coordenadas. Mapas de OpenStreetMap; búsqueda con Nominatim.</small>
                    </div>
                    <div class="field area-field" data-area-converter>
                        <label for="area_m2">Extensión (m²)</label>
                        <div class="area-input">
                            <input class="control" id="area_m2" name="area_m2" type="number" step="0.01" min="0" inputmode="decimal" placeholder="Ej.: 125000" value="{{ old('area_m2', isset($farm) && $farm->area_hectares !== null ? rtrim(rtrim(number_format((float) $farm->area_hectares * 10000, 2, '.', ''), '0'), '.') : '') }}" data-area-input>
                            <span aria-hidden="true">m²</span>
                        </div>
                        <small class="area-equivalence" data-area-output aria-live="polite">Equivale a — ha</small>
                        @error('area_m2')<span class="field-error">{{ $message }}</span>@enderror
                        @error('area_hectares')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="section-heading">
                    <h2>Contacto y operación</h2>
                    <p>Datos de referencia para el equipo responsable de la finca.</p>
                </div>
                <div class="field-grid">
                    <div class="field">
                        <label for="manager_name">Encargado</label>
                        <input class="control" id="manager_name" name="manager_name" value="{{ old('manager_name', $farm->manager_name ?? '') }}" maxlength="150">
                        @error('manager_name')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="status">Estado *</label>
                        <select class="control" id="status" name="status" required>
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('status', $farm->status ?? 'active') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('status')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="phone">Teléfono</label>
                        <input class="control" id="phone" name="phone" value="{{ old('phone', $farm->phone ?? '') }}" maxlength="40">
                        @error('phone')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="email">Correo electrónico</label>
                        <input class="control" id="email" name="email" type="email" value="{{ old('email', $farm->email ?? '') }}" maxlength="150">
                        @error('email')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field field-full">
                        <label for="notes">Notas</label>
                        <textarea class="control" id="notes" name="notes" maxlength="10000">{{ old('notes', $farm->notes ?? '') }}</textarea>
                        @error('notes')<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
                <div class="form-actions">
                    <a class="button button-secondary" href="{{ $isEditing ? route('farms.show', $farm) : route('farms.index') }}">Cancelar</a>
                    <button class="button button-primary" type="submit">{{ $isEditing ? 'Guardar cambios' : 'Guardar finca' }}</button>
                </div>
            </div>
            <aside class="side-panel">
                <h3>Fincas y animales</h3>
                <p>Después de guardar, podrás asignar esta finca al registrar o editar cada animal y revisar su inventario desde el detalle.</p>
                <ul>
                    <li>El código debe ser único.</li>
                    <li>Los animales conservan su propio potrero o corral.</li>
                    <li>Una finca con animales asociados no se puede archivar.</li>
                </ul>
            </aside>
        </div>
    </form>
@endsection
