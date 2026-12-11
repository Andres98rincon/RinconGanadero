@extends('layouts.app')

@section('title', 'Plataforma · PQR')

@section('content')
    @php
        $statusTones = ['open' => 'tag-warning', 'answered' => 'tag-active', 'waiting' => 'tag-info', 'closed' => 'tag-muted'];
        $priorityTones = ['alta' => 'tag-danger', 'normal' => 'tag-muted', 'baja' => 'tag-muted'];
        $filters = ['pendientes' => 'Pendientes', ...\App\Models\SupportTicket::STATUSES, 'todas' => 'Todas'];
    @endphp

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow">Plataforma</div>
            <h1>PQR de clientes</h1>
            <p class="page-subtitle">Peticiones, quejas, reclamos y sugerencias. Primero las de prioridad alta y las que esperan tu respuesta.</p>
        </div>
    </div>

    @include('platform.partials.nav')

    <nav class="pl-filter-chips" aria-label="Filtrar PQR">
        @foreach ($filters as $key => $label)
            <a class="pl-chip {{ $status === $key ? 'is-active' : '' }}" href="{{ route('platform.support.index', ['estado' => $key]) }}">{{ $label }}@if (isset($counts[$key])) <span>{{ $counts[$key] }}</span>@endif</a>
        @endforeach
    </nav>

    <section class="table-wrap" aria-label="PQR">
        @if ($tickets->isEmpty())
            <div class="empty-state"><strong>No hay PQR en esta lista.</strong></div>
        @else
            <table class="data-table">
                <thead><tr><th>Radicado</th><th>Cliente</th><th>Asunto</th><th>Tipo</th><th>Prioridad</th><th>Estado</th><th>Actividad</th></tr></thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td><a href="{{ route('platform.support.show', $ticket) }}"><strong>{{ $ticket->reference() }}</strong></a></td>
                            <td>{{ $ticket->tenant?->name }}<small class="animal-sub">{{ $ticket->user?->name }}</small></td>
                            <td><a href="{{ route('platform.support.show', $ticket) }}">{{ $ticket->subject }}</a><small class="animal-sub">{{ $ticket->messages_count }} mensajes</small></td>
                            <td>{{ \App\Models\SupportTicket::TYPES[$ticket->type] ?? $ticket->type }}</td>
                            <td><span class="tag {{ $priorityTones[$ticket->priority] ?? 'tag-muted' }}">{{ \App\Models\SupportTicket::PRIORITIES[$ticket->priority] ?? $ticket->priority }}</span></td>
                            <td><span class="tag {{ $statusTones[$ticket->status] ?? 'tag-muted' }}">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span></td>
                            <td>{{ $ticket->last_activity_at?->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $tickets->links() }}
        @endif
    </section>
@endsection
