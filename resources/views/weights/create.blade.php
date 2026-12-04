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
            <div class="form-step">
                <span class="form-step-number" aria-hidden="true">1</span>
                <div>
                    <h2>Busca el animal</h2>
                    <p>Escribe el arete o el nombre para cargar los animales activos.</p>
                </div>
            </div>
            <form class="weigh-search" method="GET" action="{{ route('weights.create') }}">
                <div class="field">
                    <label for="q">Buscar animal</label>
                    <input class="control" id="q" type="search" name="q" value="{{ $search }}" placeholder="Arete o nombre" maxlength="100">
                </div>
                <button class="button button-secondary" type="submit">Buscar</button>
            </form>

            @if ($animals->isEmpty())
                <div class="empty-state">
                    <strong>{{ $search || $selectedAnimalId ? 'No encontramos animales activos.' : 'Busca un animal para comenzar.' }}</strong>
                    {{ $search || $selectedAnimalId ? 'Prueba con otro arete o nombre.' : 'Escribe al menos parte del arete o del nombre para cargar coincidencias.' }}
                </div>
            @else
                <p class="field-hint">Se muestran hasta 50 animales activos. Afina la búsqueda si no encuentras el arete o nombre.</p>
                <div class="form-step">
                    <span class="form-step-number" aria-hidden="true">2</span>
                    <div>
                        <h2>Registra el peso</h2>
                        <p>El peso actual del animal se actualiza al guardar.</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('weights.store') }}" data-offline-form="weight">
                    @csrf
                    <div class="field-grid">
                        <div class="field field-full">
                            <label for="animal_id">Animal *</label>
                            <select class="control" id="animal_id" name="animal_id" required>
                                <option value="">Selecciona un animal</option>
                                @foreach ($animals as $animal)
                                    <option value="{{ $animal->id }}" @selected((string) old('animal_id', $selectedAnimalId) === (string) $animal->id)>
                                        {{ $animal->ear_tag }}{{ $animal->name ? ' · ' . $animal->name : '' }}{{ $animal->farm ? ' · ' . $animal->farm->name : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('animal_id')<span class="field-error">{{ $message }}</span>@enderror
                        </div>
                        <div class="field weigh-kg-field">
                            <label for="weight_kg">Peso (kg) *</label>
                            <div class="weigh-kg-input">
                                <input class="control" id="weight_kg" name="weight_kg" type="number" step="0.01" min="0.01" max="99999.99" inputmode="decimal" placeholder="0,00" value="{{ old('weight_kg') }}" required>
                                <span aria-hidden="true">kg</span>
                            </div>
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
