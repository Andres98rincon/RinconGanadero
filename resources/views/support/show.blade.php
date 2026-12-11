@extends('layouts.app')

@section('title', $ticket->reference())

@section('content')
    @php($statusTones = ['open' => 'tag-warning', 'answered' => 'tag-active', 'waiting' => 'tag-info', 'closed' => 'tag-muted'])

    <div class="page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('support.index') }}">Soporte y PQR</a> / {{ $ticket->reference() }}</div>
            <h1>{{ $ticket->subject }}</h1>
            <p class="page-subtitle">
                {{ \App\Models\SupportTicket::TYPES[$ticket->type] ?? $ticket->type }} · prioridad {{ mb_strtolower(\App\Models\SupportTicket::PRIORITIES[$ticket->priority] ?? $ticket->priority) }}
                · <span class="tag {{ $statusTones[$ticket->status] ?? 'tag-muted' }}">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span>
            </p>
        </div>
        @if ($ticket->status !== 'closed')
            <form method="POST" action="{{ route('support.close', $ticket) }}" data-confirm="¿Cerrar esta solicitud?">
                @csrf
                <button class="button button-secondary" type="submit">Marcar como resuelta</button>
            </form>
        @endif
    </div>

    <section class="form-panel">
        @include('support.partials.thread', ['viewerIsStaff' => false])

        <form class="ticket-reply" method="POST" action="{{ route('support.reply', $ticket) }}">
            @csrf
            <label for="body">{{ $ticket->status === 'closed' ? 'Escribe para reabrir la solicitud' : 'Responder' }}</label>
            <textarea class="control" id="body" name="body" rows="4" maxlength="5000" required>{{ old('body') }}</textarea>
            @error('body')<span class="field-error">{{ $message }}</span>@enderror
            <div class="form-actions">
                <button class="button button-primary" type="submit">Enviar mensaje</button>
            </div>
        </form>
    </section>
@endsection
