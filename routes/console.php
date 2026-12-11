<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run')->dailyAt('01:00')->withoutOverlapping();
Schedule::command('backup:clean')->dailyAt('01:30')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('activitylog:clean --force')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('notifications:dispatch-livestock')->dailyAt('06:00')->withoutOverlapping();
Schedule::command('notifications:dispatch-livestock')->dailyAt('18:00')->withoutOverlapping();
Schedule::command('weather:record')->hourly()->withoutOverlapping();
Schedule::command('billing:send-reminders')->dailyAt('08:00')->withoutOverlapping();
Schedule::command('summary:send-weekly')->weeklyOn(1, '07:00')->withoutOverlapping();
Schedule::command('accounts:prune-unverified')->dailyAt('03:00')->withoutOverlapping();

/*
 * En el hosting compartido no hay un proceso de cola corriendo siempre: cada minuto el programador atiende los
 * trabajos pendientes (como las notificaciones del hato) y se detiene cuando la cola queda vacía.
 */
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping();
