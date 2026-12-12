<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\UserInvitation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Invitaciones por correo: el administrador invita, la persona acepta desde el enlace firmado creando su
 * contraseña (o entrando con Google) y la cuenta queda activa y con el correo confirmado.
 * Solo sirve el enlace del último envío: reenviar la invitación invalida los anteriores.
 */
class InvitationController extends Controller
{
    public function show(Request $request, User $user): View|RedirectResponse
    {
        if (! $this->isCurrentInvitation($request, $user)) {
            return $this->invalid($user);
        }

        return view('auth.invitation', [
            'invitedUser' => $user->load(['tenant:id,name', 'inviter:id,name', 'roles:id,name', 'farms:id,name']),
            'acceptUrl' => $request->fullUrl(),
        ]);
    }

    public function accept(Request $request, User $user): RedirectResponse
    {
        if (! $this->isCurrentInvitation($request, $user)) {
            return $this->invalid($user);
        }

        $request->validate([
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Debes aceptar los términos de uso y la política de privacidad para usar la plataforma.',
        ]);

        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'auth_method' => 'password',
            'account_status' => 'active',
            'email_verified_at' => now(),
            'first_login_at' => now(),
            'invited_at' => null,
        ])->recordTermsAcceptance($request->ip())->save();

        Auth::login($user);
        $request->session()->regenerate();
        activity('users')->causedBy($user)->performedOn($user)->event('invitation_accepted')->log('Aceptó la invitación y creó su contraseña');

        return to_route('dashboard')->with('success', '¡Bienvenido a '.($user->tenant?->name ?? config('app.name')).'!');
    }

    public function resend(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->hasPendingInvitation(), 404);

        $user->forceFill(['invited_at' => now(), 'invited_by' => $request->user()->getKey()])->save();
        rescue(fn () => $user->notify(new UserInvitation($request->user())));
        activity('users')->causedBy($request->user())->performedOn($user)->event('invitation_resent')->log('Reenvió la invitación por correo');

        return back()->with('success', 'Reenviamos la invitación a '.$user->email.'. Los enlaces anteriores ya no sirven.');
    }

    private function isCurrentInvitation(Request $request, User $user): bool
    {
        return $request->hasValidSignature()
            && $user->hasPendingInvitation()
            && (string) $user->invited_at->getTimestamp() === (string) $request->query('sent');
    }

    private function invalid(User $user): RedirectResponse
    {
        $message = $user->account_status === 'active'
            ? 'Esta invitación ya fue aceptada. Inicia sesión con tu correo.'
            : 'El enlace de la invitación venció o fue reemplazado por uno más reciente. Pide al administrador que te la reenvíe.';

        return to_route('login')->with('error', $message);
    }
}
