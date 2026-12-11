<?php

namespace App\Providers;

use App\Actions\Fortify\AttemptToAuthenticate;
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
        Fortify::authenticateUsing(function (Request $request): ?User {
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
        });

        /*
         * El bloqueo se revisa antes de comprobar la contraseña, así que durante el bloqueo
         * ni siquiera una contraseña correcta permite entrar.
         */
        Fortify::authenticateThrough(fn (): array => array_filter([
            EnsureLoginIsNotThrottled::class,
            config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
            AttemptToAuthenticate::class,
            PrepareAuthenticatedSession::class,
        ]));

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

        /*
         * Freno de ráfagas antes de llegar a la autenticación. El bloqueo por intentos
         * fallidos (5 por cuenta o 10 por IP, durante 5 minutos) lo aplica LoginLockout.
         */
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(20)->by('login-ip|'.$request->ip()));
    }
}
