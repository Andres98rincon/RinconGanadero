@extends('layouts.app')

@section('title', 'Plataforma · Cupones')

@section('content')
    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>Cupones de descuento</h1>
            <p class="page-subtitle">Descuentos en porcentaje o valor fijo, para todos, un plan o un cliente, con fechas y número de usos.</p>
        </div>
        <div class="admin-actions">
            <a class="button button-primary" href="{{ route('platform.coupons.create') }}"><span aria-hidden="true">+</span> Nuevo cupón</a>
        </div>
    </div>

    @include('platform.partials.nav')

    <section class="table-wrap" aria-label="Cupones">
        @if ($coupons->isEmpty())
            <div class="empty-state"><strong>No hay cupones.</strong>Crea uno para ofrecer descuentos de lanzamiento o a clientes especiales.</div>
        @else
            <table class="data-table">
                <thead><tr><th>Código</th><th>Descuento</th><th>Aplica a</th><th>Vigencia</th><th>Usos</th><th>Estado</th><th></th></tr></thead>
                <tbody>
                    @foreach ($coupons as $coupon)
                        <tr>
                            <td><strong>{{ $coupon->code }}</strong>@if ($coupon->description)<small class="animal-sub">{{ $coupon->description }}</small>@endif</td>
                            <td>{{ $coupon->summary() }}</td>
                            <td>{{ $coupon->plan?->name ?? 'Todos los planes' }}<small class="animal-sub">{{ $coupon->tenant?->name ?? 'Todos los clientes' }}</small></td>
                            <td>{{ $coupon->starts_at?->format('d/m/Y') ?? 'Desde ya' }} – {{ $coupon->ends_at?->format('d/m/Y') ?? 'sin fin' }}</td>
                            <td>{{ $coupon->redemptions_count }}{{ $coupon->max_redemptions ? ' / '.$coupon->max_redemptions : '' }}</td>
                            <td><span class="tag {{ $coupon->is_active ? 'tag-active' : 'tag-muted' }}">{{ $coupon->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                            <td>
                                <div class="detail-actions">
                                    <a class="button button-secondary button-small" href="{{ route('platform.coupons.edit', $coupon) }}">Editar</a>
                                    <form method="POST" action="{{ route('platform.coupons.destroy', $coupon) }}" data-confirm="{{ $coupon->redemptions_count > 0 ? '¿Desactivar el cupón '.$coupon->code.'? Ya fue usado, así que se conserva en el historial.' : '¿Eliminar el cupón '.$coupon->code.'?' }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button button-danger button-small" type="submit">{{ $coupon->redemptions_count > 0 ? 'Desactivar' : 'Eliminar' }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
