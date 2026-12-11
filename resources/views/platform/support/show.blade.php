@extends('layouts.app')

@section('title', $ticket->reference().' · '.$ticket->tenant?->name)

@section('content')
    @php($statusTones = ['open' => 'tag-warning', 'answered' => 'tag-active', 'waiting' => 'tag-info', 'closed' => 'tag-muted'])

    <div class="page-head admin-page-head">
        <div>
            <div class="eyebrow"><a href="{{ route('platform.support.index') }}">PQR</a> / {{ $ticket->reference() }}</div>
            <h1>{{ $ticket->subject }}</h1>
            <p class="page-subtitle">
                <a href="{{ route('platform.tenants.show', $ticket->tenant) }}">{{ $ticket->tenant?->name }}</a> ({{ $ticket->tenant?->plan?->name }}) · {{ $ticket->user?->name }} · {{ $ticket->user?->email }}
                <br>{{ \App\Models\SupportTicket::TYPES[$ticket->type] ?? $ticket->type }} · prioridad {{ mb_strtolower(\App\Models\SupportTicket::PRIORITIES[$ticket->priority] ?? $ticket->priority) }}
                · <span class="tag {{ $statusTones[$ticket->status] ?? 'tag-muted' }}">{{ \App\Models\SupportTicket::STATUSES[$ticket->status] ?? $ticket->status }}</span>
            </p>
        </div>
        @if ($ticket->status !== 'closed')
            <form method="POST" action="{{ route('platform.support.close', $ticket) }}">
                @csrf
                <button class="button button-secondary" type="submit">Cerrar caso</button>
            </form>
        @endif
    </div>

    @include('platform.partials.nav')

    <section class="form-panel">
        @include('support.partials.thread', ['viewerIsStaff' => true])

        <form class="ticket-reply" method="POST" action="{{ route('platform.support.reply', $ticket) }}">
            @csrf
            <label for="body">Responder al cliente</label>
            <textarea class="control" id="body" name="body" rows="5" maxlength="5000" required>{{ old('body') }}</textarea>
            @error('body')<span class="field-error">{{ $message }}</span>@enderror
            <div class="form-actions">
                <label class="pl-inline-check"><input type="checkbox" name="close" value="1"> Cerrar el caso con esta respuesta</label>
                <button class="button button-primary" type="submit">Enviar respuesta</button>
            </div>
        </form>
    </section>
@endsection
