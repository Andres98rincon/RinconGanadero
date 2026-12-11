<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Aviso del dueño de la plataforma a sus clientes (anuncios generales o respuestas a una PQR).
 * Se guarda en la campana de notificaciones de cada usuario.
 */
class PlatformNotification extends Notification
{
    /**
     * @param  'announcement'|'support'  $kind
     */
    public function __construct(
        private readonly string $kind,
        private readonly string $title,
        private readonly string $body,
        private readonly ?string $url = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
            'date' => now()->toDateString(),
        ];
    }
}
