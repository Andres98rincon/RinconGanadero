@extends('layouts.app')

@php($isEditing = $coupon !== null)

@section('title', $isEditing ? 'Editar cupón' : 'Nuevo cupón')

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('platform.coupons.index') }}">Cupones</a> / {{ $isEditing ? $coupon->code : 'Nuevo' }}</div>
            <h1>{{ $isEditing ? 'Editar cupón' : 'Nuevo cupón' }}</h1>
        </div>
    </div>

    @include('platform.partials.nav')

    <form class="form-layout" method="POST" action="{{ $isEditing ? route('platform.coupons.update', $coupon) : route('platform.coupons.store') }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <section class="form-panel">
            <div class="field-grid">
                <div class="field">
                    <label for="code">Código *</label>
                    <input class="control" id="code" name="code" value="{{ old('code', $coupon?->code) }}" minlength="3" maxlength="40" required style="text-transform: uppercase" placeholder="LANZAMIENTO20">
                    @error('code')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="discount_type">Tipo de descuento *</label>
                    <select class="control" id="discount_type" name="discount_type" required>
                        @foreach (\App\Models\Coupon::TYPES as $type => $label)
                            <option value="{{ $type }}" @selected(old('discount_type', $coupon?->discount_type ?? 'percent') === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="discount_value">Valor del descuento *</label>
                    <input class="control" id="discount_value" name="discount_value" type="number" min="0" step="any" value="{{ old('discount_value', $coupon ? (float) $coupon->discount_value : '') }}" required>
                    <small class="field-hint">Porcentaje (1 a 100) o valor en pesos.</small>
                    @error('discount_value')<span class="field-error">{{ $message }}</span>@enderror
                </div>
                <div class="field">
                    <label for="plan_id">Solo para el plan</label>
                    <select class="control" id="plan_id" name="plan_id">
                        <option value="">Todos los planes de pago</option>
                        @foreach ($plans as $plan)
                            <option value="{{ $plan->id }}" @selected((string) old('plan_id', $coupon?->plan_id) === (string) $plan->id)>{{ $plan->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="tenant_id">Solo para el cliente</label>
                    <select class="control" id="tenant_id" name="tenant_id">
                        <option value="">Todos los clientes</option>
                        @foreach ($tenants as $tenant)
                            <option value="{{ $tenant->id }}" @selected((string) old('tenant_id', $coupon?->tenant_id) === (string) $tenant->id)>{{ $tenant->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="max_redemptions">Máximo de usos</label>
                    <input class="control" id="max_redemptions" name="max_redemptions" type="number" min="1" value="{{ old('max_redemptions', $coupon?->max_redemptions) }}" placeholder="Sin límite">
                </div>
                <div class="field">
                    <label for="starts_at">Válido desde</label>
                    <input class="control" id="starts_at" name="starts_at" type="date" value="{{ old('starts_at', $coupon?->starts_at?->toDateString()) }}">
                </div>
                <div class="field">
                    <label for="ends_at">Válido hasta</label>
                    <input class="control" id="ends_at" name="ends_at" type="date" value="{{ old('ends_at', $coupon?->ends_at?->toDateString()) }}">
                    @error('ends_at')<span class="field-error">{{ $message }}</span>@enderror
                </div>
            </div>
            <div class="field">
                <label for="description">Descripción interna</label>
                <input class="control" id="description" name="description" value="{{ old('description', $coupon?->description) }}" maxlength="255">
            </div>
            <div class="pl-switches">
                <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $coupon?->is_active ?? true))> Cupón activo</label>
            </div>
            <div class="form-actions">
                <a class="button button-secondary" href="{{ route('platform.coupons.index') }}">Cancelar</a>
                <button class="button button-primary" type="submit">{{ $isEditing ? 'Guardar cupón' : 'Crear cupón' }}</button>
            </div>
        </section>
    </form>
@endsection
