@extends('layouts.app')

@section('title', 'Registrar precios del ganado')

@section('content')
    @php
        $money = fn (?float $value): string => $value === null ? '—' : '$'.number_format($value, 0, ',', '.');
    @endphp

    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('cattle-prices.index', ['zone' => $zone]) }}">Precios del ganado</a> / Registrar</div>
            <h1>Precios del día</h1>
            <p class="page-subtitle">Anote lo que reportó la subasta, la feria o los comisionistas. Deje en blanco lo que no se negoció.</p>
        </div>
    </div>

    <form class="price-entry" method="POST" action="{{ route('cattle-prices.store') }}">
        @csrf
        <section class="form-panel">
            <div class="field-grid">
                <div class="field">
                    <label for="zone">Zona *</label>
                    <select class="control" id="zone" name="zone" required data-no-select2 onchange="window.location = '{{ route('cattle-prices.create') }}?zone=' + this.value + '&recorded_on=' + document.getElementById('recorded_on').value">
                        @foreach ($zones as $zoneKey => $label)
                            <option value="{{ $zoneKey }}" @selected(old('zone', $zone) === $zoneKey)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('zone')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="recorded_on">Fecha *</label>
                    <input class="control" id="recorded_on" name="recorded_on" type="date" max="{{ today()->toDateString() }}" value="{{ old('recorded_on', $recordedOn) }}" required>
                    @error('recorded_on')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="source">Fuente</label>
                    <input class="control" id="source" name="source" maxlength="120" placeholder="Ej.: Subasta de Villavicencio" value="{{ old('source', $source) }}">
                    @error('source')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="notes">Observaciones</label>
                    <input class="control" id="notes" name="notes" maxlength="255" placeholder="Ej.: Poca oferta por lluvias" value="{{ old('notes', $existing->first()?->notes) }}">
                </div>
            </div>
            @if ($existing->isNotEmpty())
                <p class="field-hint">Ya hay {{ $existing->count() }} {{ $existing->count() === 1 ? 'precio' : 'precios' }} para esta fecha: al guardar se actualizan. Si borra un valor, ese precio se elimina.</p>
            @endif
        </section>

        @error('prices')<div class="form-errors" role="alert">{{ $message }}</div>@enderror

        <section class="price-entry-list">
            @foreach ($categories as $key => $category)
                @php
                    $current = $existing->get($key);
                    $last = $previous->get($key);
                @endphp
                <div class="price-entry-row price-tone-{{ $category['tone'] }}">
                    <span class="price-card-icon"><x-cattle-icon :type="$category['icon']" /></span>
                    <div class="price-entry-name">
                        <strong>{{ $category['label'] }}</strong>
                        <small>{{ $category['age'] }}</small>
                        @if ($last)
                            <small class="price-entry-last">Anterior ({{ $last->recorded_on->format('d/m') }}): {{ $money($last->primaryPrice()) }}{{ $category['unit'] === 'head' ? ' por cabeza' : '/kg' }}</small>
                        @endif
                    </div>
                    <div class="field">
                        <label for="price-{{ $key }}-kg">$ por kg {{ $category['unit'] === 'kg' ? '*' : '' }}</label>
                        <input class="control" id="price-{{ $key }}-kg" name="prices[{{ $key }}][price_per_kg]" type="number" min="100" step="1" inputmode="numeric" placeholder="{{ $category['unit'] === 'kg' && $last?->price_per_kg ? (int) $last->price_per_kg : '' }}" value="{{ old("prices.{$key}.price_per_kg", $current?->price_per_kg ? (int) $current->price_per_kg : '') }}">
                        @error("prices.{$key}.price_per_kg")<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="field">
                        <label for="price-{{ $key }}-head">$ por cabeza {{ $category['unit'] === 'head' ? '*' : '' }}</label>
                        <input class="control" id="price-{{ $key }}-head" name="prices[{{ $key }}][price_per_head]" type="number" min="10000" step="1000" inputmode="numeric" placeholder="{{ $category['unit'] === 'head' && $last?->price_per_head ? (int) $last->price_per_head : '' }}" value="{{ old("prices.{$key}.price_per_head", $current?->price_per_head ? (int) $current->price_per_head : '') }}">
                        @error("prices.{$key}.price_per_head")<span class="field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            @endforeach
        </section>

        <div class="form-actions">
            <a class="button button-secondary" href="{{ route('cattle-prices.index', ['zone' => $zone]) }}">Cancelar</a>
            <button class="button button-primary" type="submit">Guardar precios</button>
        </div>
    </form>
@endsection
