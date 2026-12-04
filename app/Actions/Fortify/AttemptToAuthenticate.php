<?php

namespace App\Actions\Fortify;

use App\Services\LoginLockout;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\AttemptToAuthenticate as FortifyAttemptToAuthenticate;
use Laravel\Fortify\Contracts\LockoutResponse;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Igual que el paso de Fortify, pero el intento que alcanza el límite ya responde con
 * el bloqueo, y los últimos intentos avisan cuántos quedan.
 */
class AttemptToAuthenticate extends FortifyAttemptToAuthenticate
{
    /**
     * @param  Request  $request
     *
     * @throws ValidationException
     */
    protected function throwFailedAuthenticationException($request): Response
    {
        $this->limiter->increment($request);

        if ($this->limiter->tooManyAttempts($request)) {
            return app(LockoutResponse::class)->toResponse($request);
        }

        $remainingAttempts = $this->limiter instanceof LoginLockout ? $this->limiter->remainingAttempts($request) : null;

        throw ValidationException::withMessages([
            Fortify::username() => [
                $remainingAttempts !== null && $remainingAttempts <= 2
                    ? trans_choice('auth.failed_remaining', $remainingAttempts, ['attempts' => $remainingAttempts])
                    : trans('auth.failed'),
            ],
        ]);
    }
}
