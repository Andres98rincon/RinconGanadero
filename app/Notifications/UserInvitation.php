<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitación por correo para unirse a la ganadería: la persona invitada crea su contraseña o entra con Google.
 */
class UserInvitation extends Notification
{
    use Queueable;

    public function __construct(public User $inviter) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $appName = config('app.name');
        $accountName = $notifiable->tenant?->name ?? $appName;

        return (new MailMessage)
            ->subject("{$this->inviter->name} te invitó a {$accountName}")
            ->greeting("¡Hola, {$notifiable->name}!")
            ->line("{$this->inviter->name} te invitó a trabajar en {$accountName} dentro de {$appName}, la plataforma para llevar el ganado, la reproducción, la leche y las cuentas de la finca.")
            ->action('Aceptar la invitación', $notifiable->invitationUrl())
            ->line('Al aceptarla creas tu contraseña o entras con tu cuenta de Google. El enlace vence en '.User::INVITATION_DAYS.' días.')
            ->line('Si no esperabas esta invitación, ignora este mensaje.')
            ->salutation("Saludos,\nEl equipo de {$appName}");
    }
}
