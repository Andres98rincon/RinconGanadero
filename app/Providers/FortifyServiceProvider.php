<?php

namespace App\Providers;

use App\Actions\Fortify\AttemptToAuthenticate;
use App\Actions\Fortify\RedirectIfTwoFactorAuthenticatable;
use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\LoginLockoutResponse;
use App\Models\User;
use App\Services\LoginLockout;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\LockoutResponse;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Events\ValidTwoFactorAuthenticationCodeProvided;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

use function activity;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginRateLimiter::class, LoginLockout::class);
        $this->app->singleton(LockoutResponse::class, LoginLockoutResponse::class);
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        /*
         * La contraseña se revisa una sola vez por petición: el paso de verificación en dos pasos y el de
         * autenticación consultan el mismo resultado, así el intento y la bitácora no se registran dos veces.
         */
        Fortify::authenticateUsing(function (Request $request): ?User {
            if ($request->attributes->has('fortify.checked_user')) {
                return $request->attributes->get('fortify.checked_user');
            }

            $user = $this->checkPasswordLogin($request);
            $request->attributes->set('fortify.checked_user', $user);

            return $user;
        });

        Fortify::authenticateThrough(fn (): array => array_filter([
            EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            RedirectIfTwoFactorAuthenticatable::class,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]));

        Event::listen(ValidTwoFactorAuthenticationCodeProvided::class, function (ValidTwoFactorAuthenticationCodeProvided $event): void {
            activity('authentication')->causedBy($event->user)->event('two_factor_login')->log('Confirmó el inicio de sesión con la verificación en dos pasos');
        });

        Event::listen(TwoFactorAuthenticationFailed::class, function (TwoFactorAuthenticationFailed $event): void {
            activity('authentication')->causedBy($event->user)->event('two_factor_failed')->withProperties(['ip' => request()->ip()])->log('Código de verificación en dos pasos incorrecto');
        });

        $this->registerViewsAndLimiters();
    }

    private function checkPasswordLogin(Request $request): ?User
    {
        $email = Str::lower(trim($request->string('email')->toString()));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $password = $request->input('password');

        if (
            ! $user
            || ! $user->isActive()
            || $user->auth_method !== 'password'
            || ! is_string($password)
            || blank($user->password)
            || ! Hash::check($password, $user->password)
        ) {
            activity('authentication')
                ->event('password_login_rejected')
                ->withProperties(['provider' => 'password', 'email' => $email, 'ip' => $request->ip()])
                ->log('Intento de inicio de sesión rechazado');

            return null;
        }

        activity('authentication')
            ->causedBy($user)
            ->event('password_login')
            ->withProperties(['provider' => 'password'])
            ->log('Inicio de sesión mediante contraseña');

        return $user;
    }

    /**
     * Vistas de Fortify, bitácora de bloqueos y límites de intentos.
     */
    private function registerViewsAndLimiters(): void
    {
        Event::listen(Lockout::class, function (Lockout $event): void {
            activity('authentication')
                ->event('login_blocked')
                ->withProperties([
                    'email' => Str::lower(trim($event->request->string(Fortify::username())->toString())),
                    'ip' => $event->request->ip(),
                    'seconds_remaining' => app(LoginRateLimiter::class)->availableIn($event->request),
                ])
                ->log('Intento de inicio de sesión durante un bloqueo temporal');
        });

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::verifyEmailView(fn () => view('auth.verify-email'));
        Fortify::requestPasswordResetLinkView(fn () => view('auth.forgot-password'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', [
            'request' => $request,
        ]));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        /*
         * Freno de ráfagas antes de llegar a la autenticación. El bloqueo por intentos
         * fallidos (5 por cuenta o 10 por IP, durante 5 minutos) lo aplica LoginLockout.
         */
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)->by('login-ip|'.$request->ip()));

        /* El código de 6 dígitos se adivina por fuerza bruta si no se limita: 5 intentos por minuto por persona. */
        RateLimiter::for('two-factor', fn (Request $request): Limit => Limit::perMinute(5)->by('two-factor|'.$request->session()->get('login.id').'|'.$request->ip()));
    }
}
