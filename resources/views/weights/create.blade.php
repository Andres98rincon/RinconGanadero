@extends('layouts.app')

@section('title', 'Registrar pesaje')

@section('content')
    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('weights.index') }}">Pesajes y crecimiento</a> / Nuevo registro</div>
            <h1>Registrar pesaje</h1>
            <p class="page-subtitle">Ingresa el peso medido para actualizar el historial y el peso actual del animal.</p>
        </div>
        <div class="page-actions">
            <a class="button button-secondary" href="{{ route('weights.estimate') }}">Calcular peso con cinta</a>
        </div>
    </div>

    <div class="weigh-form-layout">
        <section class="form-panel weigh-form-panel">
            @if ($animals->isEmpty())
                <div class="empty-state">
                    <strong>No hay animales activos.</strong>
                    Registra un animal en el inventario para empezar a pesarlo.
                </div>
            @else
                <div class="form-step">
                    <span class="form-step-number" aria-hidden="true">1</span>
                    <div>
                        <h2>Elige el animal y registra el peso</h2>
                        <p>Escribe el nombre o el arete en la lista para filtrar. El peso actual se actualiza al guardar.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('weights.store') }}" data-offline-form="weight">
                    @csrf
                    <div class="field-grid">
                        <div class="field field-full">
                            <label for="animal_id">Animal *</label>
                            <select class="control" id="animal_id" name="animal_id" required data-searchable-select data-placeholder="Buscar por nombre o arete">
                                <option value="">Selecciona un animal</option>
                                @foreach ($animals as $animal)
                                    <option value="{{ $animal->id }}" @selected((string) old('animal_id', $selectedAnimalId) === (string) $animal->id)>
                                        {{ $animal->name ? $animal->name.' · ' : '' }}{{ $animal->ear_tag }}{{ $animal->farm ? ' · ' . $animal->farm->name : '' }}{{ $animal->current_weight_kg ? ' · último '.number_format((float) $animal->current_weight_kg, 1, ',', '.').' kg ('.\App\Services\WeightUnits::arrobasLabel($animal->current_weight_kg).')' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="field-hint">{{ $animals->count() }} {{ $animals->count() === 1 ? 'animal activo disponible' : 'animales activos disponibles' }}. Los vendidos no aparecen.</small>
                            @error('animal_id')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field weigh-kg-field">
                            <label for="weight_kg">Peso (kg) *</label>
                            <div class="weigh-kg-input">
                                <input class="control" id="weight_kg" name="weight_kg" type="number" step="0.01" min="0.01" max="99999.99" inputmode="decimal" placeholder="0,00" value="{{ old('weight_kg') }}" required data-arroba-source>
                                <span aria-hidden="true">kg</span>
                            </div>
                            <small class="field-hint" data-arroba-hint>1 arroba = 12,5 kg</small>
                            @error('weight_kg')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field">
                            <label for="event_date">Fecha del pesaje *</label>
                            <input class="control" id="event_date" name="event_date" type="date" max="{{ today()->toDateString() }}" value="{{ old('event_date', today()->toDateString()) }}" required>
                            @error('event_date')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field field-full">
                            <label for="description">Observaciones</label>
                            <textarea class="control" id="description" name="description" maxlength="10000" placeholder="Condición corporal, báscula usada, novedades…">{{ old('description') }}</textarea>
                            @error('description')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="form-actions">
                        <a class="button button-secondary" href="{{ route('weights.index') }}">Cancelar</a>
                        <button class="button button-primary" type="submit">Guardar pesaje</button>
                    </div>
                </form>
            @endif
        </section>

        <aside class="side-panel weigh-tips">
            <span class="weigh-tips-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24"><path d="M6 7h12l2 13H4z"/><path d="M9 7a3 3 0 0 1 6 0"/><path d="m12 12 2 3"/></svg>
            </span>
            <h3>Consejos para pesar mejor</h3>
            <ul>
                <li>Pesa siempre a la misma hora, idealmente en ayunas.</li>
                <li>Revisa que la báscula esté en cero antes de subir al animal.</li>
                <li>Registra pesajes cada 30 días para ver la ganancia diaria.</li>
                <li>Sin báscula, usa la cinta bovina para estimar el peso.</li>
            </ul>
            <a class="button button-secondary button-small" href="{{ route('weights.estimate') }}">Abrir estimador con cinta</a>
        </aside>
    </div>
@endsection
