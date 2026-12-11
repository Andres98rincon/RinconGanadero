<?php

namespace App\Services;

use App\AccessControl;
use App\Http\Controllers\AnimalEventController;
use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\CalendarReminder;
use App\Models\Farm;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\Paddock;
use App\Models\User;
use App\Notifications\LivestockReminderNotification;
use App\Services\Billing\ModuleCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class LivestockNotificationService
{
    public const CATEGORIES = [
        'vaccination' => 'Vacunaciones', 'calving' => 'Partos', 'treatment' => 'Tratamientos',
        'deworming' => 'Desparasitaciones', 'weighing' => 'Pesajes', 'health_check' => 'Controles veterinarios',
        'medication_expiry' => 'Vencimiento de medicamentos', 'supply_expiry' => 'Vencimiento de insumos', 'reminder' => 'Calendario',
        'weather' => 'Alertas de lluvia fuerte', 'pasture' => 'Rotación de potreros', 'insight' => 'Alertas inteligentes del hato',
    ];

    /** @var array<string, Collection<int, array<string, mixed>>> Alertas ya calculadas por grupo de fincas durante este envío. */
    private array $insightsByFarms = [];

    /** Días hacia adelante en los que se avisa de lluvias fuertes. */
    private const WEATHER_ALERT_MAX_DAYS = 3;

    public function __construct(
        private readonly WeatherService $weather,
        private readonly WeatherAdvisor $weatherAdvisor,
        private readonly HerdInsightService $insights,
    ) {}

    public function dispatchUpcoming(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $sent = 0;

        User::query()->where('account_status', 'active')->with('farms')->each(function (User $user) use ($today, &$sent): void {
            $preferences = NotificationPreference::query()->firstOrCreate(['user_id' => $user->id], ['enabled' => true, 'lead_days' => 1]);
            if (! $preferences->enabled) {
                return;
            }
            $end = $today->addDays($preferences->lead_days);
            $farmIds = $user->hasRole(AccessControl::SUPER_ADMIN_ROLE)
                ? $user->accessibleFarmIdsQuery()->pluck('id')
                : $user->farms()->pluck('farms.id');
            if ($farmIds->isEmpty()) {
                return;
            }
            $allowed = $preferences->categories ?: array_keys(self::CATEGORIES);
            $events = collect();
            AnimalEvent::query()->with('animal:id,ear_tag,name,farm_id')->whereIn('event_type', ['vaccination', 'deworming', 'treatment', 'health_check', 'weighing', 'medication_expiry', 'supply_expiry'])
                ->whereIn('event_type', $allowed)->whereBetween('due_date', [$today->toDateString(), $end->toDateString()])->whereHas('animal', fn ($q) => $q->whereIn('farm_id', $farmIds))->get()
                ->each(fn (AnimalEvent $event) => $events->push($this->animalEvent($event)));
            if (in_array('calving', $allowed, true)) {
                Animal::query()->whereIn('farm_id', $farmIds)->where('reproductive_status', 'pregnant')
                    ->whereBetween('expected_calving_date', [$today->toDateString(), $end->toDateString()])->get()->each(fn (Animal $animal) => $events->push($this->calving($animal)));
            }
            if (in_array('reminder', $allowed, true)) {
                CalendarReminder::query()->whereIn('farm_id', $farmIds)->whereBetween('event_date', [$today->toDateString(), $end->toDateString()])->with('animal:id,ear_tag,name')->get()->each(fn (CalendarReminder $reminder) => $events->push($this->reminder($reminder)));
            }
            if (in_array('pasture', $allowed, true)) {
                $this->pastureEvents($farmIds->all(), $today)->each(fn (array $event) => $events->push($event));
            }
            if ((in_array('insight', $allowed, true) || ! $preferences->categories) && $user->hasModule('herd-insights')) {
                $this->insightEvents($farmIds->all(), $today, ModuleCatalog::enabledFor($user))->each(fn (array $event) => $events->push($event));
            }
            if (in_array('weather', $allowed, true)) {
                $this->weatherEvents($farmIds->all(), $today, $preferences->lead_days)->each(fn (array $event) => $events->push($event));
            }

            foreach ($events as $event) {
                $key = $event['dedupe_key'] ?? $event['kind'].':'.$event['source_id'].':'.$event['date'];
                $delivery = NotificationDelivery::firstOrCreate(
                    ['user_id' => $user->id, 'reminder_key' => $key],
                    ['farm_id' => $event['farm_id'], 'sent_at' => now()],
                );
                if (! $delivery->wasRecentlyCreated) {
                    continue;
                }
                $user->notify(new LivestockReminderNotification($event + ['reminder_key' => $key]));
                $this->sendPush($user, $event);
                $delivery->update(['notification_id' => $user->notifications()->latest('created_at')->value('id')]);
                $sent++;
            }
        });

        return $sent;
    }

    /** @param array<string, mixed> $event */
    private function sendPush(User $user, array $event): void
    {
        $publicKey = config('services.notifications.vapid_public_key');
        $privateKey = config('services.notifications.vapid_private_key');
        if (blank($publicKey) || blank($privateKey)) {
            return;
        }

        $webPush = new WebPush(['VAPID' => [
            'subject' => config('services.notifications.vapid_subject'),
            'publicKey' => $publicKey,
            'privateKey' => $privateKey,
        ]]);
        foreach ($user->pushSubscriptions()->where('enabled', true)->get() as $subscription) {
            try {
                $report = $webPush->sendOneNotification(Subscription::create([
                    'endpoint' => $subscription->endpoint,
                    'publicKey' => $subscription->public_key,
                    'authToken' => $subscription->auth_token,
                    'contentEncoding' => $subscription->content_encoding ?: 'aes128gcm',
                ]), json_encode(['title' => $event['title'], 'body' => $event['body'] ?: 'Tienes un recordatorio ganadero.', 'url' => $event['url']], JSON_THROW_ON_ERROR));
                if ($report->isSubscriptionExpired()) {
                    $subscription->delete();
                } else {
                    $subscription->update(['last_used_at' => now()]);
                }
            } catch (\Throwable) {
                // A database notification is already persisted; a temporary push error must not lose it.
            }
        }
    }

    /**
     * Alertas de lluvia fuerte de las fincas con ubicación registrada.
     *
     * @param  list<int>  $farmIds
     * @return Collection<int, array<string, mixed>>
     */
    private function weatherEvents(array $farmIds, CarbonImmutable $today, int $leadDays): Collection
    {
        $days = min(self::WEATHER_ALERT_MAX_DAYS, max(1, $leadDays));

        return Farm::query()
            ->whereIn('id', $farmIds)
            ->where('status', 'active')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->flatMap(function (Farm $farm) use ($days, $today): array {
                $forecast = $this->weather->forecastFor($farm);

                if ($forecast === null) {
                    return [];
                }

                return array_map(fn (array $alert): array => [
                    'kind' => 'weather',
                    'source_id' => $farm->id.'-'.$alert['kind'],
                    'title' => $alert['title'].' en '.$farm->name,
                    'body' => $alert['message'],
                    'date' => ($alert['date'] ?? $today)->toDateString(),
                    'farm_id' => $farm->id,
                    'animal_id' => null,
                    'animal_name' => null,
                    'url' => route('weather.index', ['farm_id' => $farm->id]),
                ], $this->weatherAdvisor->heavyRainAlerts($forecast, $days));
            })
            ->values();
    }

    /**
     * Potreros que cumplieron su descanso y están listos para recibir animales. Se avisa una vez por ciclo de descanso.
     *
     * @param  list<int>  $farmIds
     * @return Collection<int, array<string, mixed>>
     */
    private function pastureEvents(array $farmIds, CarbonImmutable $today): Collection
    {
        return Paddock::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->whereIn('farm_id', $farmIds)
            ->where('status', 'active')
            ->withCount(['animals as active_animals_count' => fn ($query) => $query->where('status', 'active')])
            ->get()
            ->map(function (Paddock $paddock) use ($today): ?array {
                $status = $paddock->rotationStatus($paddock->active_animals_count, $today);

                if ($status['state'] !== 'ready') {
                    return null;
                }

                return [
                    'kind' => 'pasture',
                    'source_id' => $paddock->id,
                    'title' => 'Potrero listo para entrar: '.$paddock->name,
                    'body' => 'Cumplió '.$status['days'].' días de descanso (meta '.$status['target'].').',
                    'date' => $status['date']->toDateString(),
                    'farm_id' => $paddock->farm_id,
                    'animal_id' => null,
                    'animal_name' => null,
                    'url' => route('paddocks.index', ['farm_id' => $paddock->farm_id]),
                ];
            })
            ->filter()
            ->values();
    }

    /** @return array<string, mixed> */
    private function animalEvent(AnimalEvent $event): array
    {
        return ['kind' => $event->event_type, 'source_id' => $event->id, 'title' => $event->title ?: (AnimalEventController::TYPES[$event->event_type] ?? 'Evento ganadero'), 'body' => $event->description, 'date' => $event->due_date->toDateString(), 'farm_id' => $event->animal->farm_id, 'animal_id' => $event->animal_id, 'animal_name' => $event->animal->name ?: $event->animal->ear_tag, 'url' => route('animals.show', $event->animal_id)];
    }

    /**
     * Alertas detectadas en los datos. Se avisa una vez por alerta y periodo (por ejemplo, cada 30 días
     * mientras una vaca siga abierta), no todos los días.
     *
     * @param  list<int>  $farmIds
     * @return Collection<int, array<string, mixed>>
     */
    private function insightEvents(array $farmIds, CarbonImmutable $today, array $modules): Collection
    {
        sort($farmIds);
        $cacheKey = implode(',', $farmIds).'|'.implode(',', $modules);
        $this->insightsByFarms[$cacheKey] ??= $this->insights->forFarms($farmIds, $today, $modules);

        return $this->insightsByFarms[$cacheKey]->map(fn (array $insight): array => [
            'kind' => 'insight',
            'source_id' => $insight['key'],
            'dedupe_key' => 'insight:'.$insight['key'].':'.$insight['bucket'],
            'severity' => $insight['severity'],
            'title' => $insight['title'],
            'body' => $insight['body'],
            'date' => $today->toDateString(),
            'farm_id' => $insight['farm_id'],
            'url' => $insight['url'],
        ]);
    }

    /** @return array<string, mixed> */
    private function calving(Animal $animal): array
    {
        return ['kind' => 'calving', 'source_id' => $animal->id, 'title' => 'Parto próximo', 'body' => 'Parto probable de '.$animal->ear_tag, 'date' => $animal->expected_calving_date->toDateString(), 'farm_id' => $animal->farm_id, 'animal_id' => $animal->id, 'animal_name' => $animal->name ?: $animal->ear_tag, 'url' => route('animals.show', $animal)];
    }

    /** @return array<string, mixed> */
    private function reminder(CalendarReminder $reminder): array
    {
        return ['kind' => 'reminder', 'source_id' => $reminder->id, 'title' => $reminder->title, 'body' => $reminder->description, 'date' => $reminder->event_date->toDateString(), 'farm_id' => $reminder->farm_id, 'animal_id' => $reminder->animal_id, 'animal_name' => $reminder->animal?->name ?: $reminder->animal?->ear_tag, 'url' => $reminder->animal_id ? route('animals.show', $reminder->animal_id) : route('calendar.index')];
    }
}
