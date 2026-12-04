<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

use function activity;

/**
 * Bloqueo temporal del inicio de sesión por intentos fallidos.
 *
 * Reemplaza el limitador de Fortify. Lleva dos contadores en la caché, mediante el
 * RateLimiter de Laravel: uno por cuenta (correo) y otro por dirección IP. Al llegar
 * al límite se crea un bloqueo de duración fija que impide iniciar sesión, incluso con
 * la contraseña correcta, hasta que expira. Un inicio de sesión correcto reinicia el
 * contador de la cuenta; el de la IP no, para que nadie lo limpie entrando a su
 * propia cuenta mientras prueba contraseñas en otras.
 */
class LoginLockout extends LoginRateLimiter
{
    /** Intentos fallidos seguidos que bloquean una cuenta. */
    public const MAX_ACCOUNT_ATTEMPTS = 5;

    /** Intentos fallidos desde una misma IP, sobre cualquier cuenta, que la bloquean. */
    public const MAX_IP_ATTEMPTS = 10;

    /** Duración del bloqueo, en segundos. */
    public const LOCKOUT_SECONDS = 300;

    /** Tiempo durante el que se acumulan los intentos fallidos, en segundos. */
    public const ATTEMPT_WINDOW_SECONDS = 900;

    /**
     * Intentos fallidos acumulados por la cuenta.
     */
    public function attempts(Request $request): int
    {
        return (int) $this->limiter->attempts($this->accountKey($request));
    }

    /**
     * Intentos que le quedan a la cuenta antes del bloqueo.
     */
    public function remainingAttempts(Request $request): int
    {
        return max(0, min(
            self::MAX_ACCOUNT_ATTEMPTS - $this->attempts($request),
            self::MAX_IP_ATTEMPTS - (int) $this->limiter->attempts($this->ipKey($request)),
        ));
    }

    /**
     * Indica si la cuenta o la IP están bloqueadas.
     */
    public function tooManyAttempts(Request $request): bool
    {
        return $this->isLocked($this->accountKey($request)) || $this->isLocked($this->ipKey($request));
    }

    /**
     * Registra un intento fallido y bloquea la cuenta o la IP si llegan al límite.
     */
    public function increment(Request $request): void
    {
        $this->recordFailure($request, $this->accountKey($request), self::MAX_ACCOUNT_ATTEMPTS, 'account');
        $this->recordFailure($request, $this->ipKey($request), self::MAX_IP_ATTEMPTS, 'ip');
    }

    /**
     * Segundos que faltan para que termine el bloqueo más largo vigente.
     */
    public function availableIn(Request $request): int
    {
        return max(
            $this->limiter->availableIn($this->lockKey($this->accountKey($request))),
            $this->limiter->availableIn($this->lockKey($this->ipKey($request))),
        );
    }

    /**
     * Reinicia el contador de la cuenta tras un inicio de sesión correcto.
     */
    public function clear(Request $request): void
    {
        $this->limiter->clear($this->accountKey($request));
    }

    protected function throttleKey(Request $request): string
    {
        return $this->accountKey($request);
    }

    private function recordFailure(Request $request, string $key, int $maxAttempts, string $scope): void
    {
        if ($this->limiter->hit($key, self::ATTEMPT_WINDOW_SECONDS) < $maxAttempts) {
            return;
        }

        $this->limiter->clear($key);

        if ($this->isLocked($key)) {
            return;
        }

        $this->limiter->hit($this->lockKey($key), self::LOCKOUT_SECONDS);

        activity('authentication')
            ->event('login_lockout')
            ->withProperties([
                'scope' => $scope,
                'email' => $this->email($request),
                'ip' => $request->ip(),
                'failed_attempts' => $maxAttempts,
                'lockout_seconds' => self::LOCKOUT_SECONDS,
            ])
            ->log($scope === 'account'
                ? 'Cuenta bloqueada temporalmente por intentos fallidos'
                : 'Dirección IP bloqueada temporalmente por intentos fallidos');
    }

    private function isLocked(string $key): bool
    {
        return $this->limiter->tooManyAttempts($this->lockKey($key), 1);
    }

    private function accountKey(Request $request): string
    {
        return 'login-failures:account:'.sha1($this->email($request));
    }

    private function ipKey(Request $request): string
    {
        return 'login-failures:ip:'.sha1((string) $request->ip());
    }

    private function lockKey(string $key): string
    {
        return $key.':lock';
    }

    private function email(Request $request): string
    {
        return Str::transliterate(Str::lower(trim((string) $request->input(Fortify::username()))));
    }
}
