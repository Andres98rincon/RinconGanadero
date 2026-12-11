@extends('layouts.app')

@section('title', 'Soporte y PQR')

@section('content')
    @php($statusTones = ['open' => 'tag-warning', 'answered' => 'tag-active', 'waiting' => 'tag-info', 'closed' => 'tag-muted'])

    <div class="page-head">
        <div>
            <div class="eyebrow">Ayuda</div>
            <h1>Soporte y PQR</h1>
            <p class="page-subtitle">Peticiones, quejas, reclamos y sugerencias. Te avisamos en la campana cuando respondamos.</p>
        </div>
        <div class="detail-actions">
            <a class="button button-primary" href="{{ route('support.create') }}"><span aria-hidden="true">+</span> Nueva solicitud</a>
        </div>
    </div>

    <section class="table-wrap" aria-label="Tus solicitudes">
        @if ($tickets->isEmpty())
            <div class="empty-state"><strong>No tienes solicitudes.</strong>Escríbenos si necesitas ayuda, quieres reportar un problema o proponer una mejora.</div>
        @else
            <table class="data-table">
                <thead><tr><th>Radicado</th><th>Asunto</th><th>Tipo</th><th>Estado</th><th>Última actividad</th></tr></thead>
                <tbody>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td><a href="{{ route('support.show', $ticket) }}"><strong>{{ $ticket->reference() }}</strong></a></td>
                            <td><a href="{{ route('support.show', $ticket) }}">{{ $ticket->subject }}</a><small class="animal-sub">{{ $ticket->user?->name }} · {{ $ticket->messages_count }} mensajes</small></td>
                            <td>{{ \App\Models\SupportTicket::TYPES[$ticket->type] ?? $ticket->type }}</td>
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
