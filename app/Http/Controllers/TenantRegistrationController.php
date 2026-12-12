<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Rules\NotDisposableEmail;
use App\Services\Billing\TenantProvisioner;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/**
 * Registro público: un ganadero crea su cuenta, su usuario administrador y su primera finca.
 * Empieza en el plan de registro (gratuito, o en prueba si ese plan tiene días de prueba).
 * Para entrar a la plataforma debe confirmar su correo con el enlace que se le envía.
 */
class TenantRegistrationController extends Controller
{
    public function create(): View
    {
        return view('auth.signup', ['plan' => Plan::forRegistration()]);
    }

    public function store(Request $request, TenantProvisioner $provisioner): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email', new NotDisposableEmail],
            'phone' => ['nullable', 'string', 'max:40'],
            'account_name' => ['required', 'string', 'max:120'],
            'farm_name' => ['required', 'string', 'max:120'],
            'municipality' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
            'terms' => ['accepted'],
            // Campo oculto: una persona no lo ve ni lo llena; los robots que llenan todo sí.
            'website' => ['prohibited'],
        ], [
            'email.unique' => 'Ya existe una cuenta con este correo. Inicia sesión o recupera tu contraseña.',
            'account_name.required' => 'Escribe el nombre de tu ganadería o empresa.',
            'farm_name.required' => 'Escribe el nombre de tu finca.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'terms.accepted' => 'Debes aceptar los términos de uso y la política de privacidad para crear la cuenta.',
            'website.prohibited' => 'No pudimos crear la cuenta. Recarga la página e inténtalo de nuevo.',
        ]);
        unset($validated['website']);

        $plan = Plan::forRegistration();
        abort_if($plan === null, 503, 'El registro no está disponible en este momento.');

        $user = $provisioner->provision($validated, $plan)['user'];
        $user->recordTermsAcceptance($request->ip())->save();

        Auth::login($user);
        $request->session()->regenerate();
        activity('authentication')->causedBy($user)->event('signup')->log('Creó su cuenta');

        // Si el correo no sale (servidor de correo caído), la cuenta igual queda creada y puede pedir el reenvío.
        rescue(fn () => $user->sendEmailVerificationNotification());

        return to_route('verification.notice');
    }
}
