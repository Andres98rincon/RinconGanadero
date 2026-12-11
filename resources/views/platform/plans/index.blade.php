@extends('layouts.app')

@section('title', 'Plataforma · Planes y módulos')

@section('content')
    @php($money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.'))

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Planes y módulos</h1>
            <p class="page-subtitle">Tú decides el precio de cada plan y qué módulos son gratis o de pago.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-primary" href="{{ route('platform.plans.create') }}"><span aria-hidden="true">+</span> Nuevo plan</a>
        </div>
    </div>

    @include('platform.partials.nav')

    <section class="table-wrap pl-matrix" aria-label="Módulos por plan">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Módulo</th>
                    @foreach ($plans as $plan)
                        <th>
                            <a href="{{ route('platform.plans.edit', $plan) }}">{{ $plan->name }}</a>
                            <small class="animal-sub">{{ $plan->is_free ? 'Gratis' : $money($plan->price_monthly).'/mes' }} · {{ $plan->tenants_count }} clientes</small>
                            @if ($plan->is_default)<span class="tag tag-info">Registro</span>@endif
                            @unless ($plan->is_active)<span class="tag tag-muted">Inactivo</span>@endunless
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>Límites</strong></td>
                    @foreach ($plans as $plan)
                        <td><small>{{ $plan->max_farms ?? '∞' }} fincas · {{ $plan->max_animals ? number_format($plan->max_animals, 0, ',', '.') : '∞' }} animales · {{ $plan->max_users ?? '∞' }} usuarios</small></td>
                    @endforeach
                </tr>
                @foreach ($modules as $key => $module)
                    <tr>
                        <td><strong>{{ $module['label'] }}</strong><small class="animal-sub">{{ $module['description'] }}</small></td>
                        @foreach ($plans as $plan)
                            <td class="pl-check">{!! $plan->includesModule($key) ? '<span class="pl-yes" title="Incluido">✓</span>' : '<span class="pl-no" title="No incluido">—</span>' !!}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
    <p class="field-hint">El inicio, animales, fincas, usuarios, roles, perfil y soporte siempre están disponibles en todos los planes.</p>
@endsection
