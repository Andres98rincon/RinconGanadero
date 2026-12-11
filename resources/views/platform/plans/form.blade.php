@extends('layouts.app')

@php($isEditing = $plan !== null)

@section('title', $isEditing ? 'Editar plan '.$plan->name : 'Nuevo plan')

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('platform.plans.index') }}">Planes y módulos</a> / {{ $isEditing ? $plan->name : 'Nuevo plan' }}</div>
            <h1>{{ $isEditing ? 'Editar plan' : 'Nuevo plan' }}</h1>
            <p class="page-subtitle">Los cambios de precio aplican a los próximos pagos; los periodos ya pagados se respetan.</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="form-layout" method="POST" action="{{ $isEditing ? route('platform.plans.update', $plan) : route('platform.plans.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <section class="form-panel">
            <div class="field-grid">
                <div class="field">
                    <label for="name">Nombre *</label>
                    <input class="control" id="name" name="name" value="{{ old('name', $plan?->name) }}" maxlength="60" required>
                    @error('name')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="sort_order">Orden *</label>
                    <input class="control" id="sort_order" name="sort_order" type="number" min="0" max="255" value="{{ old('sort_order', $plan?->sort_order ?? 10) }}" required>
                </div>
                <div class="field">
                    <label for="price_monthly">Precio mensual (COP)</label>
                    <input class="control" id="price_monthly" name="price_monthly" type="number" min="0" step="100" value="{{ old('price_monthly', $plan ? (int) $plan->price_monthly : '') }}">
                    @error('price_monthly')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="price_yearly">Precio anual (COP)</label>
                    <input class="control" id="price_yearly" name="price_yearly" type="number" min="0" step="100" value="{{ old('price_yearly', $plan ? (int) $plan->price_yearly : '') }}">
                    @error('price_yearly')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="trial_days">Días de prueba al registrarse *</label>
                    <input class="control" id="trial_days" name="trial_days" type="number" min="0" max="90" value="{{ old('trial_days', $plan?->trial_days ?? 0) }}" required>
                </div>
                <div class="field">
                    <label for="max_farms">Máximo de fincas</label>
                    <input class="control" id="max_farms" name="max_farms" type="number" min="1" value="{{ old('max_farms', $plan?->max_farms) }}" placeholder="Ilimitado">
                </div>
                <div class="field">
                    <label for="max_animals">Máximo de animales activos</label>
                    <input class="control" id="max_animals" name="max_animals" type="number" min="1" value="{{ old('max_animals', $plan?->max_animals) }}" placeholder="Ilimitado">
                </div>
                <div class="field">
                    <label for="max_users">Máximo de usuarios</label>
                    <input class="control" id="max_users" name="max_users" type="number" min="1" value="{{ old('max_users', $plan?->max_users) }}" placeholder="Ilimitado">
                </div>
            </div>
            <div class="field">
                <label for="description">Descripción corta</label>
                <input class="control" id="description" name="description" value="{{ old('description', $plan?->description) }}" maxlength="255">
            </div>
            <div class="pl-switches">
                <label><input type="checkbox" name="is_free" value="1" @checked(old('is_free', $plan?->is_free))> Plan gratuito (precio 0)</label>
                <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $plan?->is_active ?? true))> Visible para contratar</label>
                <label><input type="checkbox" name="is_default" value="1" @checked(old('is_default', $plan?->is_default))> Plan con el que empiezan los nuevos registros</label>
            </div>

            <div class="section-heading">
                <h2>Módulos incluidos</h2>
                <p>Marca los módulos que trae este plan. Los no marcados se muestran con candado.</p>
            </div>
            <div class="role-grid">
                @foreach ($modules as $key => $module)
                    <label class="role-option">
                        <input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, old('modules', $selectedModules), true))>
                        <span><strong>{{ $module['label'] }}</strong><small>{{ $module['description'] }}</small></span>
                    </label>
                @endforeach
            </div>
            @error('modules.*')<span class="field-error">{{ $message }}</span>@enderror

            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('platform.plans.index') }}">Cancelar</a>
                <button class="button button-primary" type="submit">{{ $isEditing ? 'Guardar plan' : 'Crear plan' }}</button>
            </div>
        </section>
    </form>
@endsection
