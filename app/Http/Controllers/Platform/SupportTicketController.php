<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\SupportTicket;
use App\Notifications\PlatformNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Bandeja de PQR de todos los clientes para el dueño de la plataforma.
 */
class SupportTicketController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('estado', 'pendientes');

        return view('platform.support.index', [
            'tickets' => SupportTicket::query()
                ->with(['tenant', 'user'])
                ->withCount('messages')
                ->when($status === 'pendientes', fn ($query) => $query->whereIn('status', ['open', 'waiting']))
                ->when(array_key_exists($status, SupportTicket::STATUSES), fn ($query) => $query->where('status', $status))
                ->orderByRaw("CASE priority WHEN 'alta' THEN 0 WHEN 'normal' THEN 1 ELSE 2 END")
                ->latest('last_activity_at')
                ->paginate(20)
                ->withQueryString(),
            'status' => $status,
            'counts' => SupportTicket::query()->toBase()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function show(SupportTicket $ticket): View
    {
        return view('platform.support.show', ['ticket' => $ticket->load(['messages.author', 'tenant.plan', 'user'])]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']], ['body.required' => 'Escribe la respuesta.'])['body'];
        $ticket->addMessage($request->user(), $body, fromStaff: true);

        if ($request->boolean('close')) {
            $ticket->close();
        }

        $ticket->user?->notify(new PlatformNotification(
            'support',
            'Respuesta a tu '.$ticket->reference(),
            str($body)->squish()->limit(160)->toString(),
            route('support.show', $ticket),
        ));

        return to_route('platform.support.show', $ticket)->with('success', 'Respuesta enviada al cliente.');
    }

    public function close(SupportTicket $ticket): RedirectResponse
    {
        $ticket->close();

        return to_route('platform.support.show', $ticket)->with('success', 'Caso cerrado.');
    }
}
