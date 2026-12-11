<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/**
 * Verificación en dos pasos desde «Mi perfil». Sirve igual para cuentas con contraseña y con Google.
 * Activarla solo exige la sesión abierta (no debilita nada); apagarla o cambiar los códigos de respaldo
 * exige un código vigente de la aplicación o un código de respaldo, para que una sesión olvidada abierta
 * no baste para quitar la protección.
 */
class TwoFactorAuthenticationController extends Controller
{
    public function store(Request $request, EnableTwoFactorAuthentication $enable): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->backToProfile()->with('success', 'La verificación en dos pasos ya está activa.');
        }

        $enable($user);

        return $this->backToProfile();
    }

    public function confirm(Request $request, ConfirmTwoFactorAuthentication $confirm): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string']], ['code.required' => 'Escribe el código de 6 dígitos que muestra la aplicación.']);
        $user = $request->user();

        try {
            $confirm($user, $this->normalizedCode($request));
        } catch (ValidationException) {
            throw ValidationException::withMessages(['two_factor_code' => 'El código no coincide. Revisa que la hora del celular esté bien y usa el código más reciente.'])
                ->redirectTo(route('profile.edit').'#dos-pasos');
        }

        activity('users')->causedBy($user)->performedOn($user)->event('two_factor_enabled')->log('Activó la verificación en dos pasos');

        return $this->backToProfile()
            ->with('success', 'Listo: la verificación en dos pasos quedó activa. Guarda tus códigos de respaldo.')
            ->with('show_recovery_codes', true);
    }

    public function recoveryCodes(Request $request, GenerateNewRecoveryCodes $generate): RedirectResponse
    {
        $user = $request->user();
        $this->ensureCurrentCode($request, $user);
        $generate($user);
        activity('users')->causedBy($user)->performedOn($user)->event('two_factor_recovery_codes')->log('Generó nuevos códigos de respaldo');

        return $this->backToProfile()
            ->with('success', 'Generamos códigos de respaldo nuevos. Los anteriores ya no sirven.')
            ->with('show_recovery_codes', true);
    }

    public function destroy(Request $request, DisableTwoFactorAuthentication $disable): RedirectResponse
    {
        $user = $request->user();
        $wasActive = $user->hasEnabledTwoFactorAuthentication();

        if ($wasActive) {
            $this->ensureCurrentCode($request, $user);
        }

        $disable($user);

        if (! $wasActive) {
            return $this->backToProfile();
        }

        activity('users')->causedBy($user)->performedOn($user)->event('two_factor_disabled')->log('Desactivó la verificación en dos pasos');

        return $this->backToProfile()->with('success', 'La verificación en dos pasos quedó desactivada.');
    }

    private function ensureCurrentCode(Request $request, User $user): void
    {
        $request->validate(['code' => ['required', 'string']], ['code.required' => 'Escribe un código de la aplicación o un código de respaldo.']);
        $code = $this->normalizedCode($request);
        $validTotp = app(TwoFactorAuthenticationProvider::class)->verify(Fortify::currentEncrypter()->decrypt($user->two_factor_secret), $code);

        if ($validTotp) {
            return;
        }

        $recoveryCode = collect($user->recoveryCodes())->first(fn (string $candidate): bool => hash_equals($candidate, trim((string) $request->input('code'))));

        if ($recoveryCode !== null) {
            $user->replaceRecoveryCode($recoveryCode);

            return;
        }

        throw ValidationException::withMessages(['two_factor_code' => 'El código no es válido. Usa el código actual de la aplicación o uno de tus códigos de respaldo.'])
            ->redirectTo(route('profile.edit').'#dos-pasos');
    }

    private function normalizedCode(Request $request): string
    {
        return preg_replace('/\s+/', '', (string) $request->input('code'));
    }

    private function backToProfile(): RedirectResponse
    {
        return redirect()->to(route('profile.edit').'#dos-pasos');
    }
}
