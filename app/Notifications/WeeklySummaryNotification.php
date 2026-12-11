<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Resumen semanal del hato por correo y en la campana, con enlace para compartirlo por WhatsApp.
 */
class WeeklySummaryNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public array $summary,
        public string $period,
        public string $url,
        public string $whatsappText,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $milk = $this->summary['milk'];
        $sections = $this->summary['sections'];
        $message = (new MailMessage)
            ->subject('Tu resumen semanal: '.$this->period)
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line('Así le fue a '.(implode(', ', $this->summary['farm_names']) ?: 'tu hato').' '.mb_strtolower($this->period).':')
            ->line(implode(' · ', array_filter([
                '🍼 Nacimientos: '.$this->summary['births']['total'],
                $sections['reproduction'] ? '🐮 Partos: '.$this->summary['calvings'].' · ❤️ Preñeces: '.$this->summary['pregnancies'] : null,
                $sections['weights'] ? '⚖️ Pesajes: '.$this->summary['weighings']['count'] : null,
                $sections['milk'] ? '🥛 Leche: '.number_format($milk['total'], 1, ',', '.').' L'.($milk['change'] !== null ? ' ('.($milk['change'] >= 0 ? '+' : '').number_format($milk['change'], 1, ',', '.').' % frente a la semana anterior)' : '') : null,
            ])));

        if ($this->summary['alerts']['total'] > 0) {
            $message->line('⚠️ Tienes '.$this->summary['alerts']['total'].' alertas por revisar. La más importante: '.$this->summary['alerts']['top'][0]);
        }

        return $message
            ->action('Ver el resumen completo', $this->url)
            ->line('¿Lo quieres compartir con tu socio o el mayordomo? [Envíalo por WhatsApp](https://wa.me/?text='.rawurlencode($this->whatsappText).').')
            ->salutation("Saludos,\nEl equipo de ".config('app.name'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'summary',
            'title' => 'Tu resumen semanal está listo',
            'body' => $this->period.': '.implode(', ', array_filter([
                $this->summary['births']['total'].' nacimientos',
                $this->summary['sections']['weights'] ? $this->summary['weighings']['count'].' pesajes' : null,
                $this->summary['sections']['milk'] ? number_format($this->summary['milk']['total'], 1, ',', '.').' L de leche' : null,
                $this->summary['sections']['alerts'] ? $this->summary['alerts']['total'].' alertas' : null,
            ])).'.',
            'date' => now()->toDateString(),
            'url' => $this->url,
        ];
    }
}
