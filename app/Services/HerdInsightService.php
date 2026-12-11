<?php

namespace App\Services;

use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\MilkProductionRecord;
use App\Models\ReproductiveEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * «Alertas que piensan»: problemas que se descubren en los datos del hato, no recordatorios con fecha.
 *
 * Cada regla mira los registros reales (partos, servicios, diagnósticos, pesajes y ordeños) y solo avisa
 * cuando hay datos suficientes para que la conclusión sea confiable. Cada alerta explica la cifra que la
 * produjo y lleva a la pantalla donde se resuelve.
 *
 * @phpstan-type Insight array{key: string, type: string, severity: 'high'|'medium', farm_id: int, title: string, body: string, url: string, bucket: string}
 */
class HerdInsightService
{
    /** Días abiertos (sin preñez después del parto) a partir de los cuales se avisa; 150 o más es grave. */
    public const OPEN_DAYS_LIMIT = 90;

    public const OPEN_DAYS_SEVERE = 150;

    /** Días tras un servicio sin diagnóstico de preñez. */
    public const UNCONFIRMED_SERVICE_DAYS = 60;

    /** Edad (meses) en que una novilla sin parto ni preñez se considera atrasada. */
    public const HEIFER_MONTHS = 30;

    /** Días de tolerancia después de la fecha probable de parto. */
    public const OVERDUE_CALVING_DAYS = 10;

    /** Caída mínima de la ganancia diaria de un lote frente al periodo anterior (0,2 = 20 %). */
    public const WEIGHT_GAIN_DROP = 0.2;

    /** Animales con dos periodos de pesaje que necesita un lote para compararlo. */
    public const MIN_ANIMALS_PER_LOT = 3;

    /** Días mínimos entre dos pesajes para calcular una ganancia diaria. */
    public const MIN_WEIGHING_GAP_DAYS = 14;

    /** Pérdida de peso individual que se avisa: al menos 5 % y 8 kg. */
    public const WEIGHT_LOSS_RATIO = 0.05;

    public const WEIGHT_LOSS_MIN_KG = 8;

    /** Caída de la leche de la finca (últimos 3 días contra los 7 anteriores). */
    public const MILK_FARM_DROP = 0.1;

    public const MILK_FARM_SEVERE_DROP = 0.2;

    /** Caída de una vaca: 25 % con una base de al menos 4 litros diarios. */
    public const MILK_COW_DROP = 0.25;

    public const MILK_COW_MIN_BASELINE = 4.0;

    private const SEVERITY_ORDER = ['high' => 0, 'medium' => 1];

    /**
     * @param  list<int>  $farmIds
     * @param  list<string>|null  $modules  módulos del plan; null = todos
     * @return Collection<int, Insight>
     */
    public function forFarms(array $farmIds, ?CarbonImmutable $today = null, ?array $modules = null): Collection
    {
        $today ??= CarbonImmutable::today();
        $has = fn (string $module): bool => $modules === null || in_array($module, $modules, true);

        if ($farmIds === []) {
            return collect();
        }

        // Cada alerta solo aparece si el plan incluye el módulo de donde salen sus datos.
        return collect()
            ->merge($has('reproduction') ? $this->openCows($farmIds, $today) : [])
            ->merge($has('reproduction') ? $this->unconfirmedServices($farmIds, $today) : [])
            ->merge($has('reproduction') ? $this->lateHeifers($farmIds, $today) : [])
            ->merge($has('reproduction') ? $this->overdueCalvings($farmIds, $today) : [])
            ->merge($has('weights') ? $this->weightInsights($farmIds, $today, withLots: $has('paddocks')) : [])
            ->merge($has('milk-production') ? $this->milkInsights($farmIds, $today) : [])
            ->sortBy(fn (array $insight): string => self::SEVERITY_ORDER[$insight['severity']].$insight['type'].$insight['title'])
            ->values();
    }

    /**
     * Vacas paridas que siguen sin preñez confirmada después de 90 días.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function openCows(array $farmIds, CarbonImmutable $today): array
    {
        $insights = [];
        $cows = $this->activeFemales($farmIds)
            ->where(fn ($query) => $query->whereNull('reproductive_status')->orWhere('reproductive_status', '!=', 'pregnant'))
            ->whereHas('reproductiveEvents', fn ($query) => $query->where('event_type', 'calving'))
            ->with(['reproductiveEvents' => fn ($query) => $query->whereIn('event_type', ['calving', 'pregnancy_diagnosis'])->orderBy('event_date')])
            ->get();

        foreach ($cows as $cow) {
            $lastCalving = $cow->reproductiveEvents->where('event_type', 'calving')->last();
            $confirmedAfterCalving = $cow->reproductiveEvents->contains(
                fn (ReproductiveEvent $event): bool => $event->event_type === 'pregnancy_diagnosis'
                    && $event->diagnosis_result === 'pregnant'
                    && $event->event_date->greaterThan($lastCalving->event_date),
            );
            $openDays = (int) $lastCalving->event_date->diffInDays($today);

            if ($confirmedAfterCalving || $openDays < self::OPEN_DAYS_LIMIT) {
                continue;
            }

            $insights[] = $this->insight(
                type: 'open_days',
                key: 'open-days:'.$cow->id,
                severity: $openDays >= self::OPEN_DAYS_SEVERE ? 'high' : 'medium',
                farmId: $cow->farm_id,
                title: $this->animalLabel($cow).' lleva '.$openDays.' días sin preñez',
                body: 'Parió el '.$this->date($lastCalving->event_date).' y no tiene preñez confirmada. Lo ideal es que quede preñada antes de 90 días; revisa celos, servicios o pide un chequeo reproductivo.',
                url: route('animals.show', $cow),
                bucket: (string) intdiv($openDays, 30),
            );
        }

        return $insights;
    }

    /**
     * Servicios (monta o inseminación) sin diagnóstico de preñez después de 60 días.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function unconfirmedServices(array $farmIds, CarbonImmutable $today): array
    {
        $insights = [];
        $cows = $this->activeFemales($farmIds)
            ->where('reproductive_status', 'served')
            ->with(['reproductiveEvents' => fn ($query) => $query->whereIn('event_type', ['natural_mating', 'artificial_insemination'])->latest('event_date')])
            ->get();

        foreach ($cows as $cow) {
            $service = $cow->reproductiveEvents->first();

            if (! $service || $service->event_date->diffInDays($today) < self::UNCONFIRMED_SERVICE_DAYS) {
                continue;
            }

            $insights[] = $this->insight(
                type: 'unconfirmed_service',
                key: 'service:'.$service->id,
                severity: 'medium',
                farmId: $cow->farm_id,
                title: $this->animalLabel($cow).': falta confirmar la preñez',
                body: 'Recibió '.mb_strtolower(ReproductiveEvent::TYPES[$service->event_type]).' el '.$this->date($service->event_date).' ('.(int) $service->event_date->diffInDays($today).' días). Registra el diagnóstico de preñez para saber si hay que volver a servirla.',
                url: route('animals.show', $cow),
                bucket: 'once',
            );
        }

        return $insights;
    }

    /**
     * Novillas de 30 meses o más que nunca han parido ni están preñadas.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function lateHeifers(array $farmIds, CarbonImmutable $today): array
    {
        return $this->activeFemales($farmIds)
            ->where('species', 'bovine')
            ->where(fn ($query) => $query->whereNull('reproductive_status')->orWhereNotIn('reproductive_status', ['pregnant', 'served']))
            ->whereNotNull('birth_date')
            ->whereDate('birth_date', '<=', $today->subMonths(self::HEIFER_MONTHS))
            ->whereDoesntHave('reproductiveEvents', fn ($query) => $query->where('event_type', 'calving'))
            ->get()
            ->map(fn (Animal $heifer): array => $this->insight(
                type: 'late_heifer',
                key: 'heifer:'.$heifer->id,
                severity: 'medium',
                farmId: $heifer->farm_id,
                title: $this->animalLabel($heifer).' tiene '.(int) $heifer->birth_date->diffInMonths($today).' meses y no ha quedado preñada',
                body: 'Una novilla debería tener su primer parto alrededor de los 24 a 30 meses. Revisa su peso y su condición, y prográmala para servicio.',
                url: route('animals.show', $heifer),
                bucket: (string) intdiv((int) $heifer->birth_date->diffInMonths($today), 3),
            ))
            ->all();
    }

    /**
     * Preñadas cuya fecha probable de parto pasó hace más de 10 días sin registrar el parto.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function overdueCalvings(array $farmIds, CarbonImmutable $today): array
    {
        return $this->activeFemales($farmIds)
            ->where('reproductive_status', 'pregnant')
            ->whereNotNull('expected_calving_date')
            ->whereDate('expected_calving_date', '<', $today->subDays(self::OVERDUE_CALVING_DAYS))
            ->get()
            ->map(fn (Animal $cow): array => $this->insight(
                type: 'overdue_calving',
                key: 'overdue-calving:'.$cow->id,
                severity: 'high',
                farmId: $cow->farm_id,
                title: $this->animalLabel($cow).': el parto se pasó '.(int) $cow->expected_calving_date->diffInDays($today).' días',
                body: 'La fecha probable era el '.$this->date($cow->expected_calving_date).'. Si ya parió, registra el parto; si no, conviene que la revise el veterinario.',
                url: route('animals.show', $cow),
                bucket: $cow->expected_calving_date->toDateString(),
            ))
            ->all();
    }

    /**
     * Ganancia de peso por potrero (lote) frente al periodo anterior, y animales que perdieron peso.
     *
     * Para cada animal se toman sus tres últimos pesajes separados al menos 14 días: el más reciente
     * contra el anterior da la ganancia actual y el anterior contra el previo, la del periodo pasado.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function weightInsights(array $farmIds, CarbonImmutable $today, bool $withLots = true): array
    {
        $insights = [];
        $weighings = AnimalEvent::query()
            ->where('event_type', 'weighing')
            ->whereNotNull('weight_kg')
            ->whereDate('event_date', '>=', $today->subDays(240))
            ->whereHas('animal', fn ($query) => $query->whereIn('farm_id', $farmIds)->where('status', 'active'))
            ->orderBy('event_date')
            ->get(['id', 'animal_id', 'event_date', 'weight_kg'])
            ->groupBy('animal_id');

        $animals = Animal::query()->whereIn('id', $weighings->keys())->with('paddock:id,name')->get()->keyBy('id');
        $lots = [];

        foreach ($weighings as $animalId => $animalWeighings) {
            $animal = $animals->get($animalId);
            $points = $this->spacedWeighings($animalWeighings);

            if (! $animal || count($points) < 2) {
                continue;
            }

            [$previous, $latest] = array_slice($points, -2);

            if ($latest->event_date->diffInDays($today) > 45) {
                continue;
            }

            $loss = (float) $previous->weight_kg - (float) $latest->weight_kg;

            if ($loss >= self::WEIGHT_LOSS_MIN_KG && $loss >= (float) $previous->weight_kg * self::WEIGHT_LOSS_RATIO) {
                $insights[] = $this->insight(
                    type: 'weight_loss',
                    key: 'weight-loss:'.$latest->id,
                    severity: 'medium',
                    farmId: $animal->farm_id,
                    title: $this->animalLabel($animal).' perdió '.$this->number($loss, 0).' kg',
                    body: 'Pasó de '.$this->number((float) $previous->weight_kg, 0).' kg el '.$this->date($previous->event_date).' a '.$this->number((float) $latest->weight_kg, 0).' kg el '.$this->date($latest->event_date).'. Revisa su salud, parásitos y el pasto donde está.',
                    url: route('animals.show', $animal),
                    bucket: 'once',
                );
            }

            if (! $withLots || $animal->paddock_id === null || count($points) < 3) {
                continue;
            }

            $oldest = $points[count($points) - 3];
            $lots[$animal->paddock_id]['name'] = $animal->paddock?->name ?? 'Potrero';
            $lots[$animal->paddock_id]['farm_id'] = $animal->farm_id;
            $lots[$animal->paddock_id]['current'][] = $this->dailyGain($previous, $latest);
            $lots[$animal->paddock_id]['previous'][] = $this->dailyGain($oldest, $previous);
        }

        foreach ($lots as $paddockId => $lot) {
            if (count($lot['current']) < self::MIN_ANIMALS_PER_LOT) {
                continue;
            }

            $currentGain = array_sum($lot['current']) / count($lot['current']);
            $previousGain = array_sum($lot['previous']) / count($lot['previous']);

            if ($previousGain <= 0.1 || $currentGain > $previousGain * (1 - self::WEIGHT_GAIN_DROP)) {
                continue;
            }

            $drop = ($previousGain - $currentGain) / $previousGain;
            $insights[] = $this->insight(
                type: 'lot_weight_gain',
                key: 'lot-gain:'.$paddockId,
                severity: $drop >= 0.4 || $currentGain <= 0 ? 'high' : 'medium',
                farmId: $lot['farm_id'],
                title: 'El lote '.$lot['name'].' ganó '.$this->number($drop * 100, 0).' % menos peso',
                body: 'Sus '.count($lot['current']).' animales pesados ganaron en promedio '.$this->number($currentGain, 2).' kg/día, frente a '.$this->number($previousGain, 2).' kg/día en el periodo anterior. Revisa el pasto, el agua, la sal y los parásitos del lote.',
                url: route('weights.index'),
                bucket: $today->format('Y-m'),
            );
        }

        return $insights;
    }

    /**
     * Caída de la leche de cada finca y de cada vaca: promedio de los últimos 3 días contra los 7 anteriores.
     *
     * @param  list<int>  $farmIds
     * @return list<Insight>
     */
    private function milkInsights(array $farmIds, CarbonImmutable $today): array
    {
        $insights = [];
        $recentStart = $today->subDays(2);
        $baselineStart = $today->subDays(9);
        $records = MilkProductionRecord::query()
            ->whereDate('record_date', '>=', $baselineStart)
            ->whereDate('record_date', '<=', $today)
            ->whereHas('animal', fn ($query) => $query->whereIn('farm_id', $farmIds))
            ->with('animal:id,farm_id,ear_tag,name')
            ->get(['id', 'animal_id', 'record_date', 'total_liters']);

        $isRecent = fn (MilkProductionRecord $record): bool => $record->record_date->greaterThanOrEqualTo($recentStart);

        foreach ($records->groupBy(fn (MilkProductionRecord $record): int => $record->animal->farm_id) as $farmId => $farmRecords) {
            $recentDays = $farmRecords->filter($isRecent)->groupBy(fn ($record) => $record->record_date->toDateString());
            $baselineDays = $farmRecords->reject($isRecent)->groupBy(fn ($record) => $record->record_date->toDateString());

            if ($recentDays->count() < 2 || $baselineDays->count() < 5) {
                continue;
            }

            $recentAverage = $recentDays->avg(fn (Collection $day): float => (float) $day->sum('total_liters'));
            $baselineAverage = $baselineDays->avg(fn (Collection $day): float => (float) $day->sum('total_liters'));

            if ($baselineAverage > 0 && $recentAverage <= $baselineAverage * (1 - self::MILK_FARM_DROP)) {
                $drop = ($baselineAverage - $recentAverage) / $baselineAverage;
                $insights[] = $this->insight(
                    type: 'milk_drop',
                    key: 'milk-farm:'.$farmId,
                    severity: $drop >= self::MILK_FARM_SEVERE_DROP ? 'high' : 'medium',
                    farmId: (int) $farmId,
                    title: 'La producción de leche bajó '.$this->number($drop * 100, 0).' % en 3 días',
                    body: 'Promedio de '.$this->number($recentAverage, 1).' L/día en los últimos 3 días, frente a '.$this->number($baselineAverage, 1).' L/día la semana anterior. Revisa alimento, agua, calor, ordeño y posibles casos de mastitis.',
                    url: route('milk-production.index'),
                    bucket: $today->startOfWeek()->toDateString(),
                );
            }

            foreach ($farmRecords->groupBy('animal_id') as $cowRecords) {
                $cowRecent = $cowRecords->filter($isRecent);
                $cowBaseline = $cowRecords->reject($isRecent);

                if ($cowRecent->count() < 2 || $cowBaseline->count() < 4) {
                    continue;
                }

                $cowRecentAverage = (float) $cowRecent->avg('total_liters');
                $cowBaselineAverage = (float) $cowBaseline->avg('total_liters');

                if ($cowBaselineAverage < self::MILK_COW_MIN_BASELINE || $cowRecentAverage > $cowBaselineAverage * (1 - self::MILK_COW_DROP)) {
                    continue;
                }

                $cow = $cowRecords->first()->animal;
                $insights[] = $this->insight(
                    type: 'cow_milk_drop',
                    key: 'milk-cow:'.$cow->id,
                    severity: 'medium',
                    farmId: (int) $farmId,
                    title: $this->animalLabel($cow).' bajó de '.$this->number($cowBaselineAverage, 1).' a '.$this->number($cowRecentAverage, 1).' L/día',
                    body: 'Una caída brusca en una sola vaca puede ser mastitis, cojera o fiebre. Revísala en el próximo ordeño.',
                    url: route('animals.show', $cow),
                    bucket: $today->startOfWeek()->toDateString(),
                );
            }
        }

        return $insights;
    }

    /**
     * @param  Collection<int, AnimalEvent>  $weighings
     * @return list<AnimalEvent>
     */
    private function spacedWeighings(Collection $weighings): array
    {
        $points = [];

        foreach ($weighings->reverse() as $weighing) {
            $last = end($points);

            if ($last === false || $weighing->event_date->diffInDays($last->event_date) >= self::MIN_WEIGHING_GAP_DAYS) {
                $points[] = $weighing;
            }

            if (count($points) === 3) {
                break;
            }
        }

        return array_reverse($points);
    }

    private function dailyGain(AnimalEvent $from, AnimalEvent $to): float
    {
        return ((float) $to->weight_kg - (float) $from->weight_kg) / max(1, $from->event_date->diffInDays($to->event_date));
    }

    /**
     * @param  list<int>  $farmIds
     */
    private function activeFemales(array $farmIds): Builder
    {
        return Animal::query()->whereIn('farm_id', $farmIds)->where('status', 'active')->where('sex', 'female');
    }

    /**
     * @return Insight
     */
    private function insight(string $type, string $key, string $severity, int $farmId, string $title, string $body, string $url, string $bucket): array
    {
        return compact('key', 'type', 'severity', 'title', 'body', 'url', 'bucket') + ['farm_id' => $farmId];
    }

    private function animalLabel(Animal $animal): string
    {
        return trim($animal->ear_tag.' '.($animal->name ?? ''));
    }

    private function date(\DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->locale('es')->translatedFormat('j \\d\\e F');
    }

    private function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }
}
