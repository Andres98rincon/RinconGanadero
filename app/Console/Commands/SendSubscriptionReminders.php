<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SubscriptionReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Avisa a los administradores de cada cuenta 7, 3 y 1 día antes de que termine su prueba o su periodo pagado,
 * una vez cuando el plan vence y entra en días de gracia, y otra cuando pasa a solo lectura. Cada aviso sale una sola vez aunque el comando
 * corra varias veces el mismo día.
 */
class SendSubscriptionReminders extends Command
{
    /** Días antes del vencimiento en que se avisa. */
    public const LEAD_DAYS = [7, 3, 1];

    protected $signature = 'billing:send-reminders';

    protected $description = 'Avisa a los clientes que su prueba o su plan está por vencer o ya entró en gracia';

    public function handle(): int
    {
        $sent = 0;

        Tenant::query()
            ->with('plan')
            ->where('status', '!=', 'suspended')
            ->where(fn ($query) => $query->whereNotNull('trial_ends_at')->orWhereNotNull('current_period_ends_at'))
            ->orderBy('id')
            ->each(function (Tenant $tenant) use (&$sent): void {
                $reminder = $this->reminderFor($tenant);

                if ($reminder === null) {
                    return;
                }

                [$reason, $days, $dueDate] = $reminder;
                $recipients = $this->recipients($tenant);

                if ($recipients->isEmpty() || ! Cache::add("subscription-reminder:{$tenant->getKey()}:{$reason}:{$days}:{$dueDate->toDateString()}", true, now()->addDays(10))) {
                    return;
                }

                Notification::send($recipients, (new SubscriptionReminder($tenant, $reason, $days))->locale('es'));
                $sent++;
            });

        $this->info("{$sent} cuentas avisadas sobre el vencimiento de su plan.");

        return self::SUCCESS;
    }

    /**
     * @return array{0: 'trial_ending'|'renewal_due'|'grace_started'|'read_only_started', 1: int, 2: Carbon}|null
     */
    private function reminderFor(Tenant $tenant): ?array
    {
        $state = $tenant->subscriptionState();
        $dueDate = $state === 'trial' ? $tenant->trial_ends_at : $tenant->current_period_ends_at;

        if ($dueDate === null) {
            return null;
        }

        $calendarDays = (int) today()->diffInDays($dueDate->copy()->startOfDay(), false);

        return match (true) {
            $state === 'trial' && in_array($calendarDays, self::LEAD_DAYS, true) => ['trial_ending', $calendarDays, $dueDate],
            $state === 'active' && in_array($calendarDays, self::LEAD_DAYS, true) => ['renewal_due', $calendarDays, $dueDate],
            $state === 'grace' && $tenant->grace_days > 0 => ['grace_started', 0, $dueDate],
            $state === 'read_only' => ['read_only_started', 0, $dueDate],
            default => null,
        };
    }

    /**
     * Usuarios activos de la cuenta que pueden pagar el plan.
     *
     * @return Collection<int, User>
     */
    private function recipients(Tenant $tenant): Collection
    {
        return $tenant->users()
            ->where('account_status', 'active')
            ->get()
            ->filter(fn (User $user): bool => $user->can('billing.manage'))
            ->values();
    }
}
