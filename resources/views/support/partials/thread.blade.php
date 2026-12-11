{{-- Conversación de una PQR. $viewerIsStaff indica si la mira el equipo de la plataforma. --}}
<ol class="ticket-thread" aria-label="Conversación">
    @foreach ($ticket->messages as $message)
        @php($isMine = $message->from_staff === $viewerIsStaff)
        <li class="ticket-message {{ $message->from_staff ? 'is-staff' : 'is-client' }} {{ $isMine ? 'is-mine' : '' }}">
            <header>
                <strong>{{ $message->from_staff ? ($viewerIsStaff ? ($message->author?->name ?? 'Soporte') : 'Soporte '.config('app.name')) : ($message->author?->name ?? 'Cliente') }}</strong>
                <time datetime="{{ $message->created_at?->toIso8601String() }}">{{ $message->created_at?->format('d/m/Y H:i') }}</time>
            </header>
            <p>{!! nl2br(e($message->body)) !!}</p>
        </li>
    @endforeach
</ol>
