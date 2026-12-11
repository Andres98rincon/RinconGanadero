<?php

namespace App\Console\Commands;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Notifications\WeeklySummaryNotification;
use App\Services\Billing\ModuleCatalog;
use App\Services\WeeklySummaryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Cada lunes envía el resumen de la semana anterior a quienes ven el panel. Las semanas sin ningún
 * movimiento no se envían, y cada persona lo recibe una sola vez por semana aunque el comando se repita.
 */
class SendWeeklySummaries extends Command
{
    protected $signature = 'summary:send-weekly';

    protected $description = 'Envía el resumen semanal del hato (correo y campana, con enlace para WhatsApp)';

    public function handle(WeeklySummaryService $summaries): int
    {
        $weekStart = WeeklySummaryService::lastWeekStart();
        $sent = 0;

        User::query()->where('account_status', 'active')->whereNotNull('email_verified_at')->with('tenant')->each(function (User $user) use ($summaries, $weekStart, &$sent): void {
            $preference = NotificationPreference::query()->where('user_id', $user->id)->first();

            if (! $user->can('dashboard.view') || $user->isPlatformOwner() || ($preference && ! $preference->enabled)) {
                return;
            }

            $farmIds = $user->accessibleFarmIds();

            if ($farmIds === []) {
                return;
            }

            $summary = $summaries->build($farmIds, $weekStart, ModuleCatalog::enabledFor($user));

            if ($summary['is_empty'] || ! Cache::add("weekly-summary:{$user->id}:{$weekStart->toDateString()}", true, now()->addDays(8))) {
                return;
            }

            $url = route('weekly-summary.show', ['week' => $weekStart->toDateString()]);
            rescue(fn () => $user->notify(new WeeklySummaryNotification($summary, $summaries->period($summary), $url, $summaries->whatsappText($summary, $url))));
            $sent++;
        });

        $this->info("Resúmenes enviados: {$sent}");

        return self::SUCCESS;
    }
}
