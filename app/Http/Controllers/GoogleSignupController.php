<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\TenantProvisioner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Registro con Google: Google ya confirmó el nombre y el correo, así que la persona solo completa los datos de su
 * ganadería y acepta el tratamiento de datos. La cuenta nace confirmada, vinculada a Google y sin contraseña.
 * Los datos de Google viven en la sesión hasta que termina: si abandona el paso, no queda ninguna cuenta creada.
 */
class GoogleSignupController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        $pending = $this->pendingSignup($request);

        if ($pending === null) {
            return $this->expired($request);
        }

        return view('auth.google-signup', [
            'pending' => $pending,
            'plan' => Plan::forRegistration(),
        ]);
    }

    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $pending = $this->pendingSignup($request);

        if ($pending === null) {
            return $this->expired($request);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'account_name' => ['required', 'string', 'max:120'],
            'farm_name' => ['required', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'terms' => ['accepted'],
            'website' => ['prohibited'],
        ], [
            'account_name.required' => 'Escribe el nombre de tu ganadería o empresa.',
            'farm_name.required' => 'Escribe el nombre de tu finca.',
            'terms.accepted' => 'Debes aceptar los términos de uso y la política de privacidad para crear la cuenta.',
            'website.prohibited' => 'No pudimos crear la cuenta. Recarga la página e inténtalo de nuevo.',
        ]);
        unset($validated['website'], $validated['terms']);

        $plan = Plan::forRegistration();
        abort_if($plan === null, 503, 'El registro no está disponible en este momento.');

        $user = DB::transaction(function () use ($validated, $pending, $plan, $provisioner, $request): ?User {
            $alreadyRegistered = User::query()
                ->whereRaw('LOWER(email) = ?', [$pending['email']])
                ->orWhere('google_id', $pending['google_id'])
                ->lockForUpdate()
                ->exists();

            if ($alreadyRegistered) {
                return null;
            }

            $user = $provisioner->provision([...$validated, 'email' => $pending['email'], 'password' => null], $plan)['user'];
            $user->forceFill([
                'auth_method' => 'google',
                'google_id' => $pending['google_id'],
                'email_verified_at' => now(),
                'first_login_at' => now(),
            ])->recordTermsAcceptance($request->ip())->save();

            return $user;
        });

        $request->session()->forget('google_signup');

        if ($user === null) {
            return to_route('login')->with('error', 'Ya existe una cuenta con este correo. Inicia sesión con Google o con tu contraseña.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        activity('authentication')->causedBy($user)->event('signup')->withProperties(['provider' => 'google'])->log('Creó su cuenta con Google');

        return to_route('dashboard')->with('success', '¡Bienvenido! Tu cuenta y tu finca están listas.');
    }

    /**
     * @return array{email: string, google_id: string, name: string, expires_at: int}|null
     */
    private function pendingSignup(Request $request): ?array
    {
        $pending = $request->session()->get('google_signup');

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        return $pending;
    }

    private function expired(Request $request): RedirectResponse
    {
        $request->session()->forget('google_signup');

        return to_route('login')->with('error', 'Tu sesión con Google venció. Toca «Continuar con Google» de nuevo para crear tu cuenta.');
    }
}
