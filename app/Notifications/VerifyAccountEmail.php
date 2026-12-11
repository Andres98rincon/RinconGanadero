<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Correo de Rincón Ganadero para confirmar que el correo de una cuenta nueva es real y pertenece a quien la creó.
 */
class VerifyAccountEmail extends VerifyEmail
{
    protected function buildMailMessage($url): MailMessage
    {
        $appName = config('app.name');

        return (new MailMessage)
            ->subject("Confirma tu correo en {$appName}")
            ->greeting('¡Hola!')
            ->line("Gracias por crear tu cuenta en {$appName}. Para proteger tu información y la de tu ganadería, confirma que este correo es tuyo.")
            ->action('Confirmar mi correo', $url)
            ->line('El enlace vence en '.config('auth.verification.expire', 60).' minutos. Si ya venció, entra a la plataforma y pide uno nuevo.')
            ->line('Si no creaste esta cuenta, ignora este mensaje: nadie podrá usarla sin confirmar el correo.')
            ->salutation("Saludos,\nEl equipo de {$appName}");
    }
}
