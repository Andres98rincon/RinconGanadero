<?php

namespace App\Http\Controllers;

use App\Models\User;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

/**
 * Entrada con Google. Quien ya tiene cuenta (invitado por un administrador, vinculado o con contraseña) entra directo;
 * quien no tiene cuenta pasa a completar su registro (GoogleSignupController) con los datos que Google confirmó.
 */
class GoogleAuthController extends Controller
{
    /** Minutos que se guardan los datos de Google mientras la persona completa su registro. */
    public const SIGNUP_MINUTES = 15;

    public function redirect(): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        abort_unless($this->isConfigured(), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (InvalidStateException|GuzzleException $exception) {
            report($exception);

            return $this->reject('No se pudo validar la respuesta de Google. Intenta iniciar sesión nuevamente.');
        }

        $email = mb_strtolower(trim((string) $googleUser->getEmail()));
        $googleId = trim((string) $googleUser->getId());
        $isEmailVerified = filter_var($googleUser->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($email === '' || $googleId === '' || ! $isEmailVerified) {
            return $this->reject('Google no confirmó una dirección de correo válida.', $email ?: null);
        }

        $user = DB::transaction(function () use ($email, $googleId): ?User {
            $linkedUser = User::query()->where('google_id', $googleId)->lockForUpdate()->first();

            if ($linkedUser) {
                if (
                    mb_strtolower($linkedUser->email) !== $email
                    || ! $linkedUser->isActive()
                    || ! in_array($linkedUser->auth_method, ['google', 'password'], true)
                ) {
                    return null;
                }

                $linkedUser->forceFill([
                    'first_login_at' => $linkedUser->first_login_at ?? now(),
                    'email_verified_at' => $linkedUser->email_verified_at ?? now(),
                ])->save();

                return $linkedUser;
            }

            $preregisteredUser = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

            if ($preregisteredUser && $this->canLinkPasswordAccount($preregisteredUser)) {
                $preregisteredUser->forceFill([
                    'google_id' => $googleId,
                    'first_login_at' => $preregisteredUser->first_login_at ?? now(),
                ])->save();

                return $preregisteredUser;
            }

            if ($preregisteredUser && $this->isUnconfirmedPasswordAccount($preregisteredUser)) {
                return $this->claimUnconfirmedAccount($preregisteredUser, $googleId);
            }

            if (
                ! $preregisteredUser
                || $preregisteredUser->account_status !== 'pending'
                || ($preregisteredUser->auth_method !== 'google' && ! $preregisteredUser->hasPendingInvitation())
                || $preregisteredUser->google_id !== null
            ) {
                return null;
            }

            $preregisteredUser->forceFill([
                'google_id' => $googleId,
                'account_status' => 'active',
                'auth_method' => 'google',
                'invited_at' => null,
                'first_login_at' => $preregisteredUser->first_login_at ?? now(),
                'email_verified_at' => $preregisteredUser->email_verified_at ?? now(),
            ])->save();

            return $preregisteredUser;
        });

        if (! $user && ! User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $request->session()->put('google_signup', [
                'email' => $email,
                'google_id' => $googleId,
                'name' => trim((string) $googleUser->getName()),
                'expires_at' => now()->addMinutes(self::SIGNUP_MINUTES)->getTimestamp(),
            ]);

            return to_route('signup.google');
        }

        if (! $user) {
            return $this->reject('Esta cuenta no está autorizada para ingresar. Solicita acceso al administrador.', $email);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->regenerate();
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);
            activity('authentication')->causedBy($user)->event('google_login')->withProperties(['provider' => 'google', 'two_factor' => true])->log('Google confirmó su identidad; falta el código de verificación en dos pasos');

            return to_route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        activity('authentication')
            ->causedBy($user)
            ->event('google_login')
            ->withProperties(['provider' => 'google'])
            ->log('Inicio de sesión mediante Google');

        return to_route('dashboard')->with('success', 'Sesión iniciada correctamente.');
    }

    /**
     * Una cuenta con contraseña puede empezar a entrar también con Google si está activa, aún no tiene Google
     * vinculado y ya confirmó su correo. Sin esa confirmación, quien creó la cuenta pudo usar un correo ajeno y
     * seguiría entrando con su contraseña a la cuenta del verdadero dueño del correo. La contraseña sigue sirviendo.
     */
    private function canLinkPasswordAccount(User $user): bool
    {
        return $user->auth_method === 'password'
            && $user->isActive()
            && $user->google_id === null
            && $user->hasVerifiedEmail();
    }

    private function isUnconfirmedPasswordAccount(User $user): bool
    {
        return $user->auth_method === 'password'
            && $user->isActive()
            && $user->google_id === null
            && ! $user->hasVerifiedEmail();
    }

    /**
     * Google demuestra que esta persona es la dueña del correo, pero quien creó la cuenta con contraseña pudo usar
     * un correo ajeno. Por eso la cuenta queda confirmada y vinculada a Google, y se le quita la contraseña y se
     * cierran sus otras sesiones: solo el dueño del correo puede seguir entrando. Si quiere una contraseña, la crea
     * con «¿Olvidaste tu contraseña?».
     */
    private function claimUnconfirmedAccount(User $user, string $googleId): User
    {
        $user->forceFill([
            'google_id' => $googleId,
            'auth_method' => 'google',
            'password' => null,
            'remember_token' => Str::random(60),
            'email_verified_at' => now(),
            'first_login_at' => $user->first_login_at ?? now(),
        ])->save();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))->where('user_id', $user->getKey())->delete();
        }

        return $user;
    }

    private function isConfigured(): bool
    {
        return filled(config('services.google.client_id'))
            && filled(config('services.google.client_secret'))
            && filled(config('services.google.redirect'));
    }

    private function reject(string $message, ?string $email = null): RedirectResponse
    {
        activity('authentication')
            ->event('google_login_rejected')
            ->withProperties(array_filter([
                'provider' => 'google',
                'email' => $email,
            ], fn (mixed $value): bool => $value !== null))
            ->log('Intento de inicio de sesión Google rechazado');

        return to_route('login')->with('error', $message);
    }
}
