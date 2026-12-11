<?php

namespace App\Notifications;

use App\Models\Tenant;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al administrador de una cuenta de que su prueba o su periodo pagado está por terminar, o de que ya
 * terminó y la cuenta está en días de gracia o en solo lectura. Llega por correo y a la campana de notificaciones.
 */
class SubscriptionReminder extends Notification
{
    /**
     * @param  'trial_ending'|'renewal_due'|'grace_started'|'read_only_started'  $reason
     */
    public function __construct(
        public readonly Tenant $tenant,
        public readonly string $reason,
        public readonly int $days,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = config('app.name');
        $planName = $this->tenant->plan?->name ?? 'tu plan';

        $message = (new MailMessage)
            ->subject($this->title())
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line($this->body());

        if ($this->reason === 'trial_ending') {
            $message->line("Durante la prueba usaste todo lo que incluye el plan {$planName}. Si pagas ahora, sigues trabajando sin perder nada de lo que registraste.");
        } elseif ($this->reason === 'read_only_started') {
            $message->line('Puedes seguir consultando todos tus animales, fincas y reportes, pero no registrar ni cambiar información. Al pagar, todo vuelve a funcionar de inmediato.');
        } elseif ($this->reason === 'grace_started') {
            $message->line('Tu información está a salvo. Si no se registra el pago, la cuenta pasará al plan gratuito y se bloquearán los módulos que no incluye.');
        } else {
            $message->line("Renueva a tiempo para que tu equipo siga usando todos los módulos de {$planName} sin interrupciones.");
        }

        return $message
            ->action('Pagar mi plan', route('billing.index'))
            ->line('Si ya pagaste, ignora este mensaje: en cuanto se valide el pago, tu plan se actualiza solo.')
            ->salutation("Saludos,\nEl equipo de {$appName}");
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'billing',
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => route('billing.index'),
            'date' => now()->toDateString(),
        ];
    }

    public function title(): string
    {
        return match ($this->reason) {
            'trial_ending' => $this->days === 1 ? 'Tu prueba gratis termina mañana' : "Tu prueba gratis termina en {$this->days} días",
            'grace_started' => 'Tu plan venció: estás en días de gracia',
            'read_only_started' => 'Tu cuenta pasó a solo lectura',
            default => $this->days === 1 ? 'Tu plan vence mañana' : "Tu plan vence en {$this->days} días",
        };
    }

    private function body(): string
    {
        $account = $this->tenant->name;

        return match ($this->reason) {
            'trial_ending' => "La prueba gratis de {$account} termina el {$this->tenant->trial_ends_at?->translatedFormat('j \\d\\e F')}.",
            'read_only_started' => "Terminaron los días de gracia de {$account} sin registrar el pago. La cuenta queda en solo lectura hasta el {$this->tenant->readOnlyEndsAt()?->translatedFormat('j \\d\\e F')}; después pasará al plan gratuito.",
            'grace_started' => "El periodo pagado de {$account} terminó. Tienes {$this->tenant->grace_days} días de gracia para pagar sin perder ningún módulo.",
            default => "El plan de {$account} vence el {$this->tenant->current_period_ends_at?->translatedFormat('j \\d\\e F')}.",
        };
    }
}
