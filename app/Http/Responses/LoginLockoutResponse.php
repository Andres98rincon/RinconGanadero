<?php

namespace App\Http\Responses;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\LockoutResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Respuesta cuando el inicio de sesión está bloqueado: explica el motivo, dice cuánto
 * falta y deja los segundos en la sesión para que la vista muestre la cuenta regresiva.
 */
class LoginLockoutResponse implements LockoutResponse
{
    public function __construct(private LoginRateLimiter $limiter) {}

    /**
     * @param  Request  $request
     *
     * @throws ValidationException
     */
    public function toResponse($request): Response
    {
        $seconds = max(1, $this->limiter->availableIn($request));

        if ($request->hasSession()) {
            $request->session()->flash('login_lockout_seconds', $seconds);
        }

        throw ValidationException::withMessages([
            Fortify::username() => [trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ])],
        ])->status(Response::HTTP_TOO_MANY_REQUESTS);
    }
}
