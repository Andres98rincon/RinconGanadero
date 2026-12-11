<?php

namespace App\Actions\Fortify;

use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable as FortifyRedirectIfTwoFactorAuthenticatable;
use Laravel\Fortify\Fortify;

/**
 * Igual que el paso de Fortify, pero una contraseña incorrecta no se rechaza aquí: sigue al paso
 * AttemptToAuthenticate de la aplicación, que es el que cuenta el intento y avisa del bloqueo.
 */
class RedirectIfTwoFactorAuthenticatable extends FortifyRedirectIfTwoFactorAuthenticatable
{
    /**
     * @param  Request  $request
     */
    protected function validateCredentials($request): mixed
    {
        return call_user_func(Fortify::$authenticateUsingCallback, $request);
    }
}
