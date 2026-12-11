<?php

namespace App\Http\Controllers;

use App\AccessControl;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * PQR del lado del cliente: radicar peticiones, quejas, reclamos o sugerencias y conversar con soporte.
 */
class SupportController extends Controller
{
    public function index(Request $request): View
    {
        return view('support.index', [
            'tickets' => $this->tenant($request)->supportTickets()->with('user')->withCount('messages')->latest('last_activity_at')->paginate(15),
        ]);
    }

    public function create(): View
    {
        return view('support.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->tenant($request);
        $validated = $request->validate([
            'type' => ['required', Rule::in(array_keys(SupportTicket::TYPES))],
            'priority' => ['required', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'subject.required' => 'Escribe el asunto.',
            'body.required' => 'Cuéntanos el detalle de tu solicitud.',
        ]);

        $ticket = DB::transaction(function () use ($request, $tenant, $validated): SupportTicket {
            $ticket = $tenant->supportTickets()->create([
                'user_id' => $request->user()->getKey(),
                'type' => $validated['type'],
                'priority' => $validated['priority'],
                'subject' => $validated['subject'],
            ]);
            $ticket->addMessage($request->user(), $validated['body'], fromStaff: false);

            return $ticket;
        });

        Notification::send(
            User::query()->role(AccessControl::SUPER_ADMIN_ROLE)->get(),
            new PlatformNotification('support', 'Nueva '.$ticket->reference().' de '.$tenant->name, $ticket->subject, route('platform.support.show', $ticket)),
        );

        return to_route('support.show', $ticket)->with('success', 'Radicamos tu solicitud '.$ticket->reference().'. Te responderemos pronto.');
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $this->authorizeTicket($request, $ticket);

        return view('support.show', ['ticket' => $ticket->load(['messages.author', 'user'])]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']], ['body.required' => 'Escribe tu mensaje.'])['body'];

        $ticket->addMessage($request->user(), $body, fromStaff: false);

        return to_route('support.show', $ticket)->with('success', 'Mensaje enviado.');
    }

    public function close(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->authorizeTicket($request, $ticket);
        $ticket->close();

        return to_route('support.show', $ticket)->with('success', 'Cerraste la solicitud. Si necesitas algo más, responde y se abrirá de nuevo.');
    }

    private function authorizeTicket(Request $request, SupportTicket $ticket): void
    {
        abort_unless($ticket->tenant_id === $this->tenant($request)->getKey(), 404);
    }

    private function tenant(Request $request): Tenant
    {
        $tenant = $request->user()->tenant;
        abort_if($tenant === null, 404);

        return $tenant;
    }
}
