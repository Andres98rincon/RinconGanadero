<?php

namespace App\Services\Voice;

use App\Models\Animal;
use App\Models\MilkProductionRecord;
use App\Models\Paddock;
use App\Models\User;
use App\Services\Billing\ModuleCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Interpreta una frase dicha en el corral («Lucera parió una hembra hoy», «pesé la 214, 412 kilos»,
 * «Canela dio 12 litros en la mañana») y la convierte en una propuesta de registro.
 *
 * La propuesta NO guarda nada: describe el formulario de la aplicación que corresponde (sus mismos campos
 * y su misma dirección), con los valores entendidos ya puestos, lo que falta por completar y las
 * advertencias. La persona confirma o corrige, y el guardado pasa por la validación normal de ese formulario.
 */
class VoiceCommandParser
{
    public const INTENTS = [
        'calving' => ['label' => 'Parto', 'icon' => '🐮', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'abortion' => ['label' => 'Aborto', 'icon' => '💔', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'pregnancy_diagnosis' => ['label' => 'Diagnóstico de preñez', 'icon' => '🩺', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'artificial_insemination' => ['label' => 'Inseminación', 'icon' => '🧪', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'natural_mating' => ['label' => 'Monta natural', 'icon' => '🐂', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'heat' => ['label' => 'Celo', 'icon' => '❤️', 'module' => 'reproduction', 'permission' => 'reproduction.create'],
        'lot_weighing' => ['label' => 'Pesaje de un lote', 'icon' => '⚖️', 'module' => 'weights', 'permission' => 'weights.create'],
        'weighing' => ['label' => 'Pesaje', 'icon' => '⚖️', 'module' => 'weights', 'permission' => 'weights.create'],
        'milk' => ['label' => 'Producción de leche', 'icon' => '🥛', 'module' => 'milk-production', 'permission' => 'milk-production.create'],
        'vaccination' => ['label' => 'Vacunación', 'icon' => '💉', 'module' => null, 'permission' => 'animals.update'],
        'deworming' => ['label' => 'Desparasitación', 'icon' => '🪱', 'module' => null, 'permission' => 'animals.update'],
        'treatment' => ['label' => 'Tratamiento', 'icon' => '💊', 'module' => null, 'permission' => 'animals.update'],
        'health_check' => ['label' => 'Revisión sanitaria', 'icon' => '🩺', 'module' => null, 'permission' => 'animals.update'],
    ];

    /** Módulos que necesita el pesaje de un lote dictado: pesajes y potreros. */
    public const LOT_WEIGHING_MODULES = ['weights', 'paddocks'];

    /** Días de gestación de una vaca, para calcular la fecha probable de parto desde los meses de preñez. */
    public const GESTATION_DAYS = 283;

    private const MONTHS = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    ];

    private const WEEKDAYS = ['lunes' => 1, 'martes' => 2, 'miercoles' => 3, 'jueves' => 4, 'viernes' => 5, 'sabado' => 6, 'domingo' => 7];

    /** Palabras que nunca se toman como nombre de un animal aunque una vaca se llame así. */
    private const STOP_NAMES = ['la', 'el', 'una', 'uno', 'hoy', 'ayer', 'vaca', 'toro', 'lote'];

    private const CALF_WORDS = '(?:cria|crias|ternero|ternera|terneros|terneras|becerro|becerra|becerros|becerras|hembra|hembras|hembrita|macho|machos|machito|novillo|novilla|gemelos|gemelas|mellizos|mellizas)';

    private CarbonImmutable $today;

    /** @var Collection<int, Animal> */
    private Collection $animals;

    /**
     * @return array<string, mixed>
     */
    public function parse(string $spokenText, User $user, ?CarbonImmutable $today = null): array
    {
        $this->today = $today ?? CarbonImmutable::today();
        $this->animals = $this->loadAnimals($user);
        $original = trim($spokenText);
        $text = $this->normalize($original);

        if ($text === '') {
            return $this->unknown($original, 'No escuchamos nada. Toca el micrófono y habla cerca del celular.');
        }

        [$date, $dateLabel, $text] = $this->extractDate($text);
        $intent = $this->detectIntent($text);

        if ($intent === null) {
            return $this->unknown($original, 'No entendimos qué quieres registrar.');
        }

        $meta = self::INTENTS[$intent];
        $base = [
            'status' => 'ok',
            'heard' => $original,
            'intent' => $intent,
            'title' => $meta['label'],
            'icon' => $meta['icon'],
            'date_label' => $dateLabel,
            'warnings' => [],
        ];

        if (! $user->can($meta['permission'])) {
            return [...$base, 'status' => 'forbidden', 'message' => 'Tu usuario no tiene permiso para registrar '.mb_strtolower($meta['label']).'. Pídeselo al administrador.'];
        }

        $requiredModules = $intent === 'lot_weighing' ? self::LOT_WEIGHING_MODULES : array_filter([$meta['module']]);

        foreach ($requiredModules as $module) {
            if (! $user->hasModule($module)) {
                return [...$base, 'status' => 'locked', 'message' => 'Tu plan no incluye el módulo «'.ModuleCatalog::label($module).'», que se necesita para registrar '.mb_strtolower($meta['label']).'.', 'upgrade_url' => route('billing.locked', ['module' => $module])];
            }
        }

        if ($intent === 'lot_weighing') {
            return $this->lotWeighing($base, $text, $date);
        }

        return match ($intent) {
            'calving' => $this->calving($base, $text, $date),
            'abortion' => $this->abortion($base, $text, $date),
            'pregnancy_diagnosis' => $this->pregnancyDiagnosis($base, $text, $date),
            'artificial_insemination', 'natural_mating' => $this->service($base, $text, $date, $intent),
            'heat' => $this->heat($base, $text, $date),
            'weighing' => $this->weighing($base, $text, $date),
            'milk' => $this->milk($base, $text, $date),
            default => $this->healthEvent($base, $text, $date, $intent),
        };
    }

    /**
     * Interpreta una línea dictada durante el pesaje de un lote: «214, cuatrocientos doce» o solo «412».
     *
     * @param  list<int>  $animalIds
     * @return array{animal_id: int|null, weight: float|null}
     */
    public function parseLotEntry(string $spokenText, array $animalIds, User $user): array
    {
        $this->today = CarbonImmutable::today();
        $this->animals = $this->loadAnimals($user)->whereIn('id', $animalIds)->values();
        $text = $this->normalize($spokenText);
        $numbers = $this->allNumbers($text);
        $weight = $this->quantity($text, '(?:kilos?|kilogramos?|kg|k)');
        $animal = null;

        foreach ($numbers as $number) {
            $match = $this->animals->first(fn (Animal $candidate): bool => $this->tagKey($candidate->ear_tag) === $this->tagKey((string) $number)
                || ltrim(preg_replace('/\D/', '', $candidate->ear_tag), '0') === ltrim((string) $number, '0'));

            if ($match && (count($numbers) > 1 || $weight !== null)) {
                $animal = $match;
                break;
            }
        }

        $animal ??= $this->matchAnimals($text)->first();

        if ($weight === null) {
            $remaining = array_values(array_filter($numbers, fn (string $number): bool => $animal === null || ltrim($number, '0') !== ltrim(preg_replace('/\D/', '', $animal->ear_tag), '0')));
            $weight = isset($remaining[0]) ? (float) end($remaining) : null;
        }

        return ['animal_id' => $animal?->id, 'weight' => $weight];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function calving(array $base, string $text, CarbonImmutable $date): array
    {
        $calfTags = [];

        if (preg_match_all('/\b(?:chapeta|arete|numero|marcad[oa] con)\s+(?:el\s+|la\s+)?([a-z]*\s?\d[\w-]*)/', $text, $tagMatches, PREG_OFFSET_CAPTURE)) {
            $calfStart = preg_match('/\b'.self::CALF_WORDS.'\b/', $text, $calfWord, PREG_OFFSET_CAPTURE) === 1 ? $calfWord[0][1] : PHP_INT_MAX;

            foreach ($tagMatches[1] as [$tag, $offset]) {
                if ($offset > $calfStart) {
                    $calfTags[] = strtoupper(str_replace(' ', '', $tag));
                    $text = str_replace($tag, ' ', $text);
                }
            }
        }

        $calfName = preg_match('/\b(?:le pusimos|le puse|se llama|se va a llamar|de nombre)\s+(?:de nombre\s+|por nombre\s+)?([a-z]+)/', $text, $nameMatch) === 1
            && ! in_array($nameMatch[1], ['chapeta', 'arete', 'numero', 'la', 'el', 'un', 'una', 'de'], true)
            ? Str::title($nameMatch[1])
            : null;
        $calfWeight = $this->quantity($text, '(?:kilos?|kilogramos?|kg)');
        $isTwins = preg_match('/\b(gemel|mellis|mellez|2 (cria|ternero|ternera|becerr|hembra|macho))/', $text) === 1;
        $females = preg_match_all('/\b(hembra|hembras|hembrita|ternera|terneras|becerra|becerras|novilla|gemelas|mellizas)\b/', $text);
        $males = preg_match_all('/\b(macho|machos|machito|ternero|terneros|becerro|becerros|novillo|torito)\b/', $text);
        $calfCount = max(1, min(4, $isTwins ? 2 : max(1, (int) $females + (int) $males)));
        $sexes = [];

        for ($index = 0; $index < $calfCount; $index++) {
            $sexes[] = $index < $females ? 'female' : ($index < $females + $males ? 'male' : ($females + $males === 0 ? null : ($females > 0 ? 'female' : 'male')));
        }

        if ($isTwins && $females + $males === 1) {
            $sexes = array_fill(0, 2, $females ? 'female' : 'male');
        }

        $difficulty = match (true) {
            preg_match('/\b(cesarea|cesaria|operaron|operada)\b/', $text) === 1 => 'cesarean',
            preg_match('/\b(asistid\w*|ayud\w*|jala\w*|halamos|dificil|complicad\w*|veterinario la saco)\b/', $text) === 1 => 'assisted',
            default => 'normal',
        };

        [$sire, $text] = $this->extractSire($text);
        $proposal = $this->withAnimal($base, $text, 'female', 'reproduction');
        $cow = $proposal['animal'];

        if ($cow?->reproductive_status !== null && $cow->reproductive_status !== 'pregnant') {
            $proposal['warnings'][] = $this->animalLabel($cow).' no tenía preñez registrada. Puedes guardar el parto igual.';
        }

        $fields = [
            $this->animalField($proposal, 'female', 'Madre'),
            $this->hidden('event_type', 'calving'),
            $this->dateField('event_date', 'Fecha del parto', $date),
            $this->select('calving_difficulty', 'Cómo fue el parto', ['normal' => 'Normal', 'assisted' => 'Asistido', 'cesarean' => 'Cesárea'], $difficulty, true),
        ];

        foreach ($sexes as $index => $sex) {
            $number = count($sexes) > 1 ? ' '.($index + 1) : '';
            $fields[] = $this->select("calves[{$index}][sex]", 'Sexo de la cría'.$number, ['female' => 'Hembra', 'male' => 'Macho'], $sex, true);
            $fields[] = $this->text("calves[{$index}][ear_tag]", 'Chapeta de la cría'.$number, $calfTags[$index] ?? null, required: true, hint: isset($calfTags[$index]) ? null : 'Dicta o escribe el número de chapeta que le pusiste.');
            $fields[] = $this->text("calves[{$index}][name]", 'Nombre de la cría'.$number.' (opcional)', $index === 0 ? $calfName : null);
            $fields[] = $this->number("calves[{$index}][birth_weight_kg]", 'Peso al nacer'.$number.' (opcional)', $index === 0 ? $calfWeight : null, 'kg', 0, 99999.99);
        }

        $fields = [...$fields, ...$this->sireFields($sire, required: false), $this->textarea('notes', 'Observaciones', null)];
        $calfDescription = $this->calfDescription($sexes);

        return [
            ...$proposal,
            'action' => route('reproduction.store'),
            'fields' => $fields,
            'summary' => ($cow ? $this->animalLabel($cow) : 'La vaca').' parió '.$calfDescription.' '.$this->dateText($date).($difficulty !== 'normal' ? ' (parto '.($difficulty === 'assisted' ? 'asistido' : 'por cesárea').')' : '').'.',
            'record_noun' => 'el parto',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function abortion(array $base, string $text, CarbonImmutable $date): array
    {
        $months = $this->quantity($text, '(?:meses|mes)');
        $weeks = $this->quantity($text, '(?:semanas|semana)') ?? ($months !== null ? round($months * 4.345) : null);
        $proposal = $this->withAnimal($base, $text, 'female', 'reproduction');

        return [
            ...$proposal,
            'action' => route('reproduction.store'),
            'fields' => [
                $this->animalField($proposal, 'female', 'Vaca'),
                $this->hidden('event_type', 'abortion'),
                $this->dateField('event_date', 'Fecha del aborto', $date),
                $this->number('gestation_weeks', 'Semanas de gestación (opcional)', $weeks, 'semanas', 1, 45, 1),
                $this->textarea('notes', 'Observaciones', null),
            ],
            'summary' => ($proposal['animal'] ? $this->animalLabel($proposal['animal']) : 'La vaca').' abortó '.$this->dateText($date).($weeks ? ' con unas '.(int) $weeks.' semanas de gestación' : '').'.',
            'record_noun' => 'el aborto',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function pregnancyDiagnosis(array $base, string $text, CarbonImmutable $date): array
    {
        $negative = preg_match('/\b(vacia|no (esta|quedo|salio) (prenada|cargada)|no (esta|quedo) prenada|no quedo|salio vacia|negativ\w*|sin prenez)\b/', $text) === 1;
        $result = $negative ? 'not_pregnant' : 'pregnant';
        $months = $this->quantity($text, '(?:meses|mes)');
        $weeks = $this->quantity($text, '(?:semanas|semana)');
        $daysPregnant = $months !== null ? (int) round($months * 30.4) : ($weeks !== null ? (int) round($weeks * 7) : null);
        $expectedCalving = $result === 'pregnant' && $daysPregnant !== null && $daysPregnant < self::GESTATION_DAYS
            ? $date->addDays(self::GESTATION_DAYS - $daysPregnant)
            : null;
        $proposal = $this->withAnimal($base, $text, 'female', 'reproduction');

        if ($result === 'pregnant' && $proposal['animal']?->reproductive_status === 'pregnant') {
            $proposal['warnings'][] = $this->animalLabel($proposal['animal']).' ya figura como preñada. Al guardar se actualiza la fecha probable de parto.';
        }

        if ($result === 'pregnant' && $expectedCalving === null) {
            $proposal['warnings'][] = 'Para una preñez hay que indicar la fecha probable de parto. Puedes decir «preñada de 3 meses» y la calculamos.';
        }

        return [
            ...$proposal,
            'action' => route('reproduction.store'),
            'fields' => [
                $this->animalField($proposal, 'female', 'Vaca'),
                $this->hidden('event_type', 'pregnancy_diagnosis'),
                $this->dateField('event_date', 'Fecha del diagnóstico', $date),
                $this->select('diagnosis_result', 'Resultado', ['pregnant' => 'Preñada', 'not_pregnant' => 'Vacía'], $result, true),
                [...$this->dateField('expected_calving_date', 'Fecha probable de parto', $expectedCalving, required: false, allowFuture: true), 'show_if' => ['diagnosis_result' => 'pregnant'], 'hint' => $daysPregnant ? 'Calculada con '.($months !== null ? $this->numberText($months).' meses' : $this->numberText((float) $weeks).' semanas').' de preñez.' : null],
                $this->textarea('notes', 'Observaciones', null),
            ],
            'summary' => ($proposal['animal'] ? $this->animalLabel($proposal['animal']) : 'La vaca').($result === 'pregnant' ? ' está preñada' : ' salió vacía').($daysPregnant && $result === 'pregnant' ? ' de '.($months !== null ? $this->numberText($months).' meses' : $this->numberText((float) $weeks).' semanas') : '').' ('.$this->dateText($date).').',
            'record_noun' => 'el diagnóstico',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function service(array $base, string $text, CarbonImmutable $date, string $intent): array
    {
        $semenCode = preg_match('/\b(?:pajilla|pajuela|pajita|semen|termo)\s+(?:de |del |codigo |numero )?([a-z0-9-]+(?:\s\d+)?)/', $text, $semenMatch) === 1 ? strtoupper($semenMatch[1]) : null;
        $technician = preg_match('/\b(?:tecnico|inseminador|la insemino|lo hizo)\s+(?:es\s+)?([a-z]+(?:\s[a-z]+)?)/', $text, $technicianMatch) === 1 ? Str::title($technicianMatch[1]) : null;
        [$sire, $text] = $this->extractSire($text);
        $proposal = $this->withAnimal($base, $text, 'female', 'reproduction');
        $fields = [
            $this->animalField($proposal, 'female', 'Vaca'),
            $this->hidden('event_type', $intent),
            $this->dateField('event_date', 'Fecha del servicio', $date),
            ...$this->sireFields($sire, required: true),
        ];

        if ($intent === 'artificial_insemination') {
            $fields[] = $this->text('semen_code', 'Código de la pajilla (opcional)', $semenCode);
            $fields[] = $this->text('technician', 'Inseminador (opcional)', $technician);
        }

        $fields[] = $this->textarea('notes', 'Observaciones', null);
        $sireText = $sire['animal'] ? ' con el toro '.$this->animalLabel($sire['animal']) : ($sire['name'] ? ' con '.$sire['name'] : '');

        if (! $sire['animal'] && ! $sire['name']) {
            $proposal['warnings'][] = 'Falta el toro o el semen usado: dilo («con el toro Tornado») o escríbelo abajo.';
        }

        return [
            ...$proposal,
            'action' => route('reproduction.store'),
            'fields' => $fields,
            'summary' => ($proposal['animal'] ? $this->animalLabel($proposal['animal']) : 'La vaca').($intent === 'artificial_insemination' ? ' fue inseminada' : ' recibió monta natural').$sireText.' '.$this->dateText($date).'.',
            'record_noun' => 'el servicio',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function heat(array $base, string $text, CarbonImmutable $date): array
    {
        $proposal = $this->withAnimal($base, $text, 'female', 'reproduction');

        return [
            ...$proposal,
            'action' => route('reproduction.store'),
            'fields' => [
                $this->animalField($proposal, 'female', 'Vaca'),
                $this->hidden('event_type', 'heat'),
                $this->dateField('event_date', 'Fecha del celo', $date),
                $this->textarea('notes', 'Observaciones', null),
            ],
            'summary' => ($proposal['animal'] ? $this->animalLabel($proposal['animal']) : 'La vaca').' está en celo ('.$this->dateText($date).').',
            'record_noun' => 'el celo',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function weighing(array $base, string $text, CarbonImmutable $date): array
    {
        $weight = $this->quantity($text, '(?:kilos?|kilogramos?|kg|k)');
        $proposal = $this->withAnimal($base, $text, null, 'weights');
        $animal = $proposal['animal'];

        if ($weight === null && $animal !== null) {
            $numbers = array_values(array_filter($this->allNumbers($text), fn (string $number): bool => ltrim($number, '0') !== ltrim(preg_replace('/\D/', '', $animal->ear_tag), '0')));
            $weight = isset($numbers[0]) ? (float) end($numbers) : null;
        }

        if ($weight === null) {
            $proposal['warnings'][] = 'No escuchamos el peso. Dilo con la palabra kilos, por ejemplo «412 kilos».';
        } elseif ($animal?->current_weight_kg && abs($weight - (float) $animal->current_weight_kg) > (float) $animal->current_weight_kg * 0.3) {
            $proposal['warnings'][] = 'Revisa el peso: su último registro fue '.$this->numberText((float) $animal->current_weight_kg).' kg y ahora serían '.$this->numberText($weight).' kg.';
        }

        if ($weight !== null && $weight > 1500) {
            $proposal['warnings'][] = $this->numberText($weight).' kg es un peso muy alto para un animal. ¿Lo dijiste bien?';
        }

        return [
            ...$proposal,
            'action' => route('weights.store'),
            'fields' => [
                $this->animalField($proposal, null, 'Animal'),
                $this->dateField('event_date', 'Fecha del pesaje', $date),
                $this->number('weight_kg', 'Peso', $weight, 'kg', 0.01, 99999.99, required: true),
                $this->textarea('description', 'Observaciones', null),
            ],
            'summary' => ($animal ? $this->animalLabel($animal) : 'El animal').' pesó '.($weight !== null ? $this->numberText($weight).' kg' : '…').' '.$this->dateText($date).'.',
            'record_noun' => 'el pesaje',
        ];
    }

    /**
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function milk(array $base, string $text, CarbonImmutable $date): array
    {
        $unit = '(?:litros?|lts?|l)';
        $morning = $this->quantityNear($text, $unit, '(?:manana|madrugada|primer ordeno|am)');
        $evening = $this->quantityNear($text, $unit, '(?:tarde|noche|segundo ordeno|pm)');
        $total = $this->quantity($text, $unit);

        if ($morning === null && $evening === null && $total !== null) {
            $morning = $total;
        }

        $proposal = $this->withAnimal($base, $text, 'female', 'milk-production');
        $cow = $proposal['animal'];

        if ($morning === null && $evening === null) {
            $proposal['warnings'][] = 'No escuchamos los litros. Di por ejemplo «12 litros en la mañana y 8 en la tarde».';
        }

        if ($morning === null && $evening === null || ($morning !== null && $evening === null && preg_match('/\b(manana|tarde|noche)\b/', $text) !== 1)) {
            $proposal['warnings'][] = 'Lo guardaremos como ordeño de la mañana. Si fue en la tarde, muévelo abajo.';
        }

        foreach ([$morning, $evening] as $liters) {
            if ($liters !== null && $liters > 45) {
                $proposal['warnings'][] = $this->numberText($liters).' litros en un solo ordeño es mucho para una vaca. ¿Lo dijiste bien?';
            }
        }

        if ($cow && MilkProductionRecord::query()->where('animal_id', $cow->id)->whereDate('record_date', $date)->exists()) {
            $proposal['warnings'][] = $this->animalLabel($cow).' ya tiene leche registrada el '.$date->format('d/m/Y').'. Para cambiarla, edita ese registro en Producción de leche.';
        }

        $parts = array_filter([
            $morning !== null ? $this->numberText($morning).' L en la mañana' : null,
            $evening !== null ? $this->numberText($evening).' L en la tarde' : null,
        ]);

        return [
            ...$proposal,
            'action' => route('milk-production.store'),
            'fields' => [
                $this->animalField($proposal, 'female', 'Vaca'),
                $this->dateField('record_date', 'Fecha del ordeño', $date),
                $this->number('morning_liters', 'Ordeño de la mañana', $morning, 'L', 0, 99999.99),
                $this->number('evening_liters', 'Ordeño de la tarde', $evening, 'L', 0, 99999.99),
                $this->textarea('notes', 'Observaciones', null),
            ],
            'summary' => ($cow ? $this->animalLabel($cow) : 'La vaca').' dio '.($parts ? implode(' y ', $parts) : '…').' '.$this->dateText($date).'.',
            'record_noun' => 'la producción',
        ];
    }

    /**
     * Vacunas, desparasitaciones, tratamientos y revisiones: se guardan en la bitácora del animal.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function healthEvent(array $base, string $text, CarbonImmutable $date, string $intent): array
    {
        $product = match ($intent) {
            'vaccination' => preg_match('/\b(?:contra|para|de)\s+(?:la |el )?([a-z]+(?:\s(?:y|bovina|bovino|negra|sintomatico)\s?[a-z]*)?)/', $text, $match) === 1 ? $match[1] : null,
            'deworming' => preg_match('/\b(?:con|usando)\s+(?:el |la )?([a-z]+)/', $text, $match) === 1 ? $match[1] : null,
            'treatment' => preg_match('/\b(?:apliq\w*|inyect\w*|pus\w*|dimos|di|trat\w*)\s+(?:le |con )?(?:una |un |el |la )?(?:dosis de |inyeccion de )?([a-z]+(?:\s[a-z]+)?)/', $text, $match) === 1 ? $match[1] : null,
            default => null,
        };
        $product = $product !== null ? trim(preg_replace('/\b(a|la|el|al|hoy|ayer|por|para)\b.*$/', '', $product)) : null;
        $titles = [
            'vaccination' => 'Vacuna'.($product ? ' contra '.$product : ''),
            'deworming' => 'Desparasitación'.($product ? ' con '.$product : ''),
            'treatment' => 'Tratamiento'.($product ? ': '.$product : ''),
            'health_check' => 'Revisión veterinaria',
        ];
        $cost = null;

        if (preg_match('/\$\s?(\d+(?:\.\d+)?)(\s+mil)?|(\d+(?:\.\d+)?)(\s+mil)?\s+pesos|(?:cost\w*|valio|vale|pagamos|pague)\s+(?:de\s+)?(\d+(?:\.\d+)?)(\s+mil)?/', $text, $costMatch) === 1) {
            $amount = (float) (($costMatch[1] ?? '') ?: (($costMatch[3] ?? '') ?: ($costMatch[5] ?? 0)));
            $thousands = filled($costMatch[2] ?? null) || filled($costMatch[4] ?? null) || filled($costMatch[6] ?? null);
            $cost = $amount * ($thousands ? 1000 : 1);
        }
        $dueDate = null;

        if (preg_match('/\b(?:refuerzo|repetir|repite|repetimos|otra dosis|siguiente dosis|volver)\b.*?\b(?:en|dentro de)\s+(\d+)\s*(dias?|semanas?|mes(?:es)?)/', $text, $dueMatch) === 1) {
            $amount = (int) $dueMatch[1];
            $dueDate = match (true) {
                str_starts_with($dueMatch[2], 'dia') => $date->addDays($amount),
                str_starts_with($dueMatch[2], 'semana') => $date->addWeeks($amount),
                default => $date->addMonths($amount),
            };
        }

        $proposal = $this->withAnimal($base, $text, null, null);
        $animal = $proposal['animal'];

        return [
            ...$proposal,
            'action' => route('animals.events.store', $animal?->id ?? '__ANIMAL__'),
            'action_template' => route('animals.events.store', '__ANIMAL__'),
            'fields' => [
                $this->animalField($proposal, null, 'Animal'),
                $this->hidden('event_type', $intent),
                $this->dateField('event_date', 'Fecha', $date),
                $this->text('title', 'Qué se hizo', Str::ucfirst($titles[$intent]), required: true),
                $this->number('cost', 'Costo (opcional)', $cost, '$', 0, 9999999999.99),
                $this->dateField('due_date', 'Próxima dosis (opcional)', $dueDate, required: false, allowFuture: true),
                $this->textarea('description', 'Observaciones', null),
            ],
            'summary' => Str::ucfirst($titles[$intent]).' a '.($animal ? $this->animalLabel($animal) : '…').' '.$this->dateText($date).($dueDate ? '; próxima dosis el '.$dueDate->format('d/m/Y') : '').'.',
            'record_noun' => 'el registro',
        ];
    }

    /**
     * «Pesé el lote 2»: abre la lista de los animales de ese potrero para dictar el peso de cada uno.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function lotWeighing(array $base, string $text, CarbonImmutable $date): array
    {
        $paddocks = Paddock::query()->whereIn('farm_id', $this->animals->pluck('farm_id')->unique())->orderBy('name')->get(['id', 'name', 'code', 'farm_id']);
        $paddock = null;

        if (preg_match('/\b(?:lote|potrero)\s+(?:de\s+|del\s+|la\s+|el\s+)?([a-z0-9]+(?:\s[a-z0-9]+)?)/', $text, $lotMatch) === 1) {
            $spoken = trim($lotMatch[1]);
            $firstWord = strtok($spoken, ' ');
            $paddock = $paddocks->first(function (Paddock $candidate) use ($spoken, $firstWord): bool {
                $name = $this->normalize($candidate->name);
                $nameWithoutPrefix = trim(preg_replace('/^(lote|potrero)\s+/', '', $name));
                $codeDigits = ltrim(preg_replace('/\D/', '', (string) $candidate->code), '0');

                return in_array($nameWithoutPrefix, [$spoken, $firstWord], true)
                    || $name === $spoken
                    || (ctype_digit($firstWord) && ($codeDigits === ltrim($firstWord, '0') || preg_match('/\b'.$firstWord.'\b/', $nameWithoutPrefix) === 1));
            });
        }

        $average = $this->quantityNear($text, '(?:kilos?|kg)', '(?:promedio|en promedio|media)', contextFirst: true) ?? $this->quantity($text, '(?:kilos?|kg)');
        $animals = $paddock ? $this->animals->where('paddock_id', $paddock->id)->sortBy('ear_tag', SORT_NATURAL)->values() : collect();
        $warnings = [];

        if ($paddock && $animals->isEmpty()) {
            $warnings[] = 'El potrero '.$paddock->name.' no tiene animales activos asignados.';
        }

        if ($average !== null) {
            $warnings[] = 'Dijiste un promedio de '.$this->numberText($average).' kg. Para que las alertas de ganancia de peso sean exactas, guardamos el peso de cada animal: díctalos uno por uno («214, cuatrocientos doce»). Si solo pesaste el promedio, puedes usarlo para todos.';
        }

        return [
            ...$base,
            'status' => $paddock ? 'ok' : 'needs_paddock',
            'message' => $paddock ? null : 'No identificamos el lote. Elige el potrero.',
            'warnings' => $warnings,
            'action' => route('workday.store'),
            'date' => $date->toDateString(),
            'average' => $average,
            'paddock' => $paddock ? ['id' => $paddock->id, 'name' => $paddock->name] : null,
            'paddock_options' => $paddocks->map(fn (Paddock $candidate): array => ['value' => $candidate->id, 'label' => $candidate->name])->values()->all(),
            'animals' => $animals->map(fn (Animal $animal): array => [
                'id' => $animal->id,
                'label' => $this->animalLabel($animal),
                'last_weight' => $animal->current_weight_kg !== null ? (float) $animal->current_weight_kg : null,
            ])->all(),
            'summary' => $paddock ? 'Pesaje '.(preg_match('/^(lote|potrero)\b/i', $paddock->name) === 1 ? 'del ' : 'del lote ').$paddock->name.' ('.$animals->count().' animales) '.$this->dateText($date).'.' : 'Pesaje de un lote '.$this->dateText($date).'.',
            'record_noun' => 'los pesajes',
        ];
    }

    /**
     * @return Collection<int, Animal>
     */
    public function lotAnimals(User $user, int $paddockId): Collection
    {
        return $this->loadAnimals($user)->where('paddock_id', $paddockId)->sortBy('ear_tag', SORT_NATURAL)->values();
    }

    /**
     * Busca el animal mencionado y arma la parte común de la propuesta.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function withAnimal(array $base, string $text, ?string $requiredSex, ?string $module): array
    {
        $eligible = $this->eligibleAnimals($requiredSex, $module);
        $matches = $this->matchAnimals($text);
        $eligibleMatches = $matches->filter(fn (Animal $animal): bool => $eligible->contains('id', $animal->id))->values();
        $proposal = [...$base, 'animal' => null, 'candidates' => []];

        if ($eligibleMatches->count() === 1) {
            $proposal['animal'] = $eligibleMatches->first();
        } elseif ($eligibleMatches->count() > 1) {
            $proposal['status'] = 'needs_animal';
            $proposal['message'] = 'Encontramos varios animales con ese nombre o número. Elige cuál es.';
            $proposal['candidates'] = $eligibleMatches->pluck('id')->all();
        } elseif ($matches->isNotEmpty()) {
            $animal = $matches->first();
            $proposal['status'] = 'needs_animal';
            $proposal['message'] = match (true) {
                $requiredSex === 'female' && $animal->sex !== 'female' => $this->animalLabel($animal).' está registrado como macho; este registro es solo para hembras. Elige la vaca correcta.',
                $module === 'reproduction' && $animal->species !== 'bovine' => $this->animalLabel($animal).' no es bovino; la reproducción se registra solo para ganado bovino.',
                default => $this->animalLabel($animal).' no sirve para este registro. Elige otro animal.',
            };
        } else {
            $proposal['status'] = 'needs_animal';
            $proposal['message'] = 'No reconocimos el animal. Di su número de chapeta o su nombre, o elígelo en la lista.';
        }

        $proposal['animal_options'] = $eligible->map(fn (Animal $animal): array => ['value' => $animal->id, 'label' => $this->animalLabel($animal)])->values()->all();

        return $proposal;
    }

    /**
     * @return Collection<int, Animal>
     */
    private function eligibleAnimals(?string $requiredSex, ?string $module): Collection
    {
        return $this->animals
            ->when($requiredSex !== null, fn (Collection $animals) => $animals->where('sex', $requiredSex))
            ->when(in_array($module, ['reproduction', 'milk-production'], true), fn (Collection $animals) => $animals->where('species', 'bovine'))
            ->sortBy('ear_tag', SORT_NATURAL)
            ->values();
    }

    /**
     * Animales mencionados en el texto: por chapeta exacta, por nombre completo o, si no hay nada más, por
     * el número final de la chapeta («la 214» para «HT-0214»). Las cantidades con unidad no cuentan.
     *
     * @return Collection<int, Animal>
     */
    private function matchAnimals(string $text): Collection
    {
        $searchText = preg_replace('/\b\d+(?:\.\d+)?\s*(?:kilos?|kilogramos?|kg|k|litros?|lts?|l|pesos|mil|meses|mes|semanas?|dias?|anos?|horas?)\b/', ' ', $text);
        $words = preg_split('/\s+/', trim($searchText)) ?: [];
        $keys = $words;

        for ($index = 0; $index < count($words) - 1; $index++) {
            $keys[] = $words[$index].$words[$index + 1];
        }

        $keys = array_map(fn (string $key): string => $this->tagKey($key), $keys);
        $strong = $this->animals->filter(function (Animal $animal) use ($keys, $searchText): bool {
            $tag = $this->tagKey($animal->ear_tag);
            $name = $this->normalize((string) $animal->name);

            return ($tag !== '' && in_array($tag, $keys, true))
                || (mb_strlen($name) >= 3 && ! in_array($name, self::STOP_NAMES, true) && preg_match('/\b'.preg_quote($name, '/').'\b/', $searchText) === 1);
        });

        if ($strong->isNotEmpty()) {
            return $strong->values();
        }

        $numbers = array_filter($words, fn (string $word): bool => ctype_digit($word));

        return $this->animals->filter(function (Animal $animal) use ($numbers): bool {
            $digits = ltrim(preg_replace('/\D/', '', $animal->ear_tag), '0');

            return $digits !== '' && in_array($digits, array_map(fn (string $number): string => ltrim($number, '0'), $numbers), true);
        })->values();
    }

    /**
     * Toro o semen usado: «con el toro Tornado», «del toro 512», «con semen de Brahman».
     *
     * @return array{0: array{animal: Animal|null, name: string|null}, 1: string}
     */
    private function extractSire(string $text): array
    {
        if (preg_match('/\b(?:con|del|por|de)\s+(?:el\s+)?(?:toro|semental|reproductor|semen de|semen del|pajilla de)\s+([a-z0-9-]+(?:\s[a-z0-9-]+)?)/', $text, $match) !== 1) {
            return [['animal' => null, 'name' => null], $text];
        }

        $spoken = trim($match[1]);
        $firstWord = strtok($spoken, ' ');
        $sire = $this->animals->where('sex', 'male')->first(function (Animal $animal) use ($spoken, $firstWord): bool {
            $name = $this->normalize((string) $animal->name);

            return in_array($name, [$spoken, $firstWord], true) || in_array($this->tagKey($animal->ear_tag), [$this->tagKey($spoken), $this->tagKey($firstWord)], true);
        });

        return [
            ['animal' => $sire, 'name' => $sire ? null : Str::title($firstWord)],
            str_replace($match[0], ' ', $text),
        ];
    }

    /**
     * @param  array{animal: Animal|null, name: string|null}  $sire
     * @return list<array<string, mixed>>
     */
    private function sireFields(array $sire, bool $required): array
    {
        $males = $this->animals->where('sex', 'male')->where('species', 'bovine')->sortBy('ear_tag', SORT_NATURAL);

        return [
            $this->select('sire_animal_id', 'Toro del hato'.($required ? '' : ' (opcional)'), ['' => '— Ninguno / semen externo —'] + $males->mapWithKeys(fn (Animal $male): array => [$male->id => $this->animalLabel($male)])->all(), $sire['animal']?->id, false),
            $this->text('sire_name', 'Nombre del toro o del semen'.($required ? ' (si no es del hato)' : ' (opcional)'), $sire['name'], hint: $required ? 'Llena uno de los dos: el toro del hato o el nombre.' : null),
        ];
    }

    /**
     * @return array{0: CarbonImmutable, 1: string, 2: string}
     */
    private function extractDate(string $text): array
    {
        $patterns = [
            '/\b(antier|anteayer|antes de ayer|antes de anoche)\b/' => fn (): CarbonImmutable => $this->today->subDays(2),
            '/\b(ayer|anoche)\b/' => fn (): CarbonImmutable => $this->today->subDay(),
            '/\bhace\s+(\d+)\s+dias?\b/' => fn (array $match): CarbonImmutable => $this->today->subDays((int) $match[1]),
            '/\bhace\s+(\d+)\s+semanas?\b/' => fn (array $match): CarbonImmutable => $this->today->subWeeks((int) $match[1]),
            '/\b(?:el\s+)?(\d{1,2})\s+de\s+('.implode('|', array_keys(self::MONTHS)).')(?:\s+(?:de\s+|del\s+)?(\d{4}))?\b/' => function (array $match): ?CarbonImmutable {
                $year = isset($match[3]) && $match[3] !== '' ? (int) $match[3] : $this->today->year;

                if (! checkdate(self::MONTHS[$match[2]], (int) $match[1], $year)) {
                    return null;
                }

                $date = CarbonImmutable::create($year, self::MONTHS[$match[2]], (int) $match[1])->startOfDay();

                return $date->greaterThan($this->today) && ! (isset($match[3]) && $match[3] !== '') ? $date->subYear() : $date;
            },
            '/\b(?:el|este|el pasado|el dia)\s+('.implode('|', array_keys(self::WEEKDAYS)).')(?:\s+pasado)?\b/' => function (array $match): CarbonImmutable {
                $daysBack = ($this->today->dayOfWeekIso - self::WEEKDAYS[$match[1]] + 7) % 7;

                return $this->today->subDays($daysBack);
            },
            '/\b(hoy|ahorita|ahora)\b/' => fn (): CarbonImmutable => $this->today,
        ];

        foreach ($patterns as $pattern => $resolver) {
            if (preg_match($pattern, $text, $match) === 1) {
                $date = $resolver($match);

                if ($date === null) {
                    continue;
                }

                $cleanText = trim(preg_replace('/\s+/', ' ', str_replace($match[0], ' ', $text)));

                if ($date->greaterThan($this->today)) {
                    $date = $this->today;
                }

                return [$date, $this->dateText($date), $cleanText];
            }
        }

        return [$this->today, 'hoy', $text];
    }

    private function detectIntent(string $text): ?string
    {
        $rules = [
            'lot_weighing' => '/\b(lote|potrero)\b.*\b(pes\w*|kilos?|kg|bascula)\b|\b(pes\w*|bascula)\b.*\b(lote|potrero)\b/',
            'abortion' => '/\b(aborto|aborta\w*|abortada|malpario|perdio la cria|perdio el ternero|bota la cria)\b/',
            'calving' => '/\b(pario|parieron|pare|(?<!de )(?<!probable )parto|tuvo\s+(?:1\s+|su\s+)?(?:cria|ternero|ternera|becerro|becerra|hembra|macho|gemelos|mellizos)|nacio|nacieron|dio a luz|cayo la cria)\b/',
            'pregnancy_diagnosis' => '/\b(prenada|prenez|cargada|palpe|palpamos|palpacion|palpada|ecografia|diagnostico|vacia|quedo prenada|no quedo)\b/',
            'artificial_insemination' => '/\b(insemin\w*|pajilla|pajuela|pajita)\b/',
            'natural_mating' => '/\b(monta|monto|montada|montaron|cubrio|cubierta|servida|le echamos el toro|le pusimos el toro|la pisó|la piso)\b/',
            'heat' => '/\b(celo|en calor|alborotada|brincando|esta caliente)\b/',
            'milk' => '/\b(litros?|lts|ordeno|ordene|ordenamos|ordenada|leche)\b/',
            'vaccination' => '/\b(vacun\w*)\b/',
            'deworming' => '/\b(desparasit\w*|purg\w*|vermifug\w*)\b/',
            'treatment' => '/\b(trate|tratamos|tratamiento|tratada|tratado|inyecte|inyectamos|aplique|aplicamos|le puse|le pusimos|le di|le dimos|antibiotico|curacion|cure|curamos|medicamento)\b/',
            'weighing' => '/\b(pese|pesa|peso|pesamos|pesada|pesado|pesaje|kilos?|kg|bascula)\b/',
            'health_check' => '/\b(veterinari\w*|chequeo|revision|revise|revisamos|reviso)\b/',
        ];

        foreach ($rules as $intent => $pattern) {
            if (preg_match($pattern, $text) === 1) {
                return $intent;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function unknown(string $heard, string $message): array
    {
        return [
            'status' => 'unknown',
            'heard' => $heard,
            'message' => $message,
            'examples' => [
                'Lucera parió una hembra hoy, chapeta 515',
                'Pesé la 214, cuatrocientos doce kilos',
                'Canela dio 12 litros en la mañana y 8 en la tarde',
                'Inseminé a Canela con el toro Tornado',
                'Palpé a la 305, preñada de 3 meses',
                'Vacuné a la 214 contra aftosa',
                'Pesé el lote 2',
            ],
        ];
    }

    /**
     * @return Collection<int, Animal>
     */
    private function loadAnimals(User $user): Collection
    {
        return Animal::query()
            ->whereIn('farm_id', $user->accessibleFarmIds())
            ->where('status', 'active')
            ->get(['id', 'ear_tag', 'name', 'sex', 'species', 'farm_id', 'paddock_id', 'reproductive_status', 'current_weight_kg', 'birth_date']);
    }

    private function normalize(string $text): string
    {
        $text = mb_strtolower(Str::ascii($text));
        $text = preg_replace(['/(\d)\.(\d)/', '/(\d),(\d)/'], ['$1§$2', '$1¤$2'], $text);
        $text = preg_replace('/[^a-z0-9§¤\s$-]/u', ' ', $text);
        $text = str_replace(['§', '¤'], ['.', ','], $text);
        $text = preg_replace('/\b(n|no|nro|num)\s+(?=\d)/', 'numero ', $text);

        return SpokenNumbers::toDigits(trim(preg_replace('/\s+/', ' ', $text)));
    }

    private function tagKey(string $value): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(Str::ascii($value)));
    }

    private function quantity(string $text, string $unitPattern): ?float
    {
        return preg_match('/\b(\d+(?:\.\d+)?)\s*'.$unitPattern.'\b/', $text, $match) === 1 ? (float) $match[1] : null;
    }

    /**
     * Cantidad dicha junto a una palabra (antes o después): «12 litros en la mañana», «en la tarde 8».
     */
    private function quantityNear(string $text, string $unitPattern, string $contextPattern, bool $contextFirst = false): ?float
    {
        $patterns = [
            '/\b(\d+(?:\.\d+)?)\s*(?:'.$unitPattern.')?\s*(?:en\s+la\s+|por\s+la\s+|de\s+la\s+|en\s+el\s+|esta\s+|este\s+|el\s+|la\s+)?'.$contextPattern.'\b/',
            '/\b'.$contextPattern.'\s*(?:dio\s+|fueron\s+|fue\s+|hubo\s+|son\s+|de\s+)?(\d+(?:\.\d+)?)/',
        ];

        if ($contextFirst) {
            $patterns = array_reverse($patterns);
        }

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return (float) $match[1];
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function allNumbers(string $text): array
    {
        preg_match_all('/\b\d+(?:\.\d+)?\b/', $text, $matches);

        return $matches[0];
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @return array<string, mixed>
     */
    private function animalField(array $proposal, ?string $requiredSex, string $label): array
    {
        return [
            'name' => 'animal_id',
            'label' => $label,
            'type' => 'animal',
            'value' => $proposal['animal']?->id,
            'required' => true,
            'candidates' => $proposal['candidates'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function hidden(string $name, string $value): array
    {
        return ['name' => $name, 'type' => 'hidden', 'value' => $value];
    }

    /**
     * @return array<string, mixed>
     */
    private function dateField(string $name, string $label, ?CarbonImmutable $date, bool $required = true, bool $allowFuture = false): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'date', 'value' => $date?->toDateString(), 'required' => $required, 'max' => $allowFuture ? null : $this->today->toDateString()];
    }

    /**
     * @param  array<int|string, string>  $options
     * @return array<string, mixed>
     */
    private function select(string $name, string $label, array $options, int|string|null $value, bool $required): array
    {
        return [
            'name' => $name,
            'label' => $label,
            'type' => 'select',
            'value' => $value,
            'required' => $required,
            'options' => collect($options)->map(fn (string $optionLabel, int|string $optionValue): array => ['value' => (string) $optionValue, 'label' => $optionLabel])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function text(string $name, string $label, ?string $value, bool $required = false, ?string $hint = null): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'text', 'value' => $value, 'required' => $required, 'hint' => $hint];
    }

    /**
     * @return array<string, mixed>
     */
    private function textarea(string $name, string $label, ?string $value): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'textarea', 'value' => $value, 'required' => false];
    }

    /**
     * @return array<string, mixed>
     */
    private function number(string $name, string $label, ?float $value, string $suffix, float $min, float $max, float $step = 0.01, bool $required = false): array
    {
        return ['name' => $name, 'label' => $label, 'type' => 'number', 'value' => $value, 'suffix' => $suffix, 'min' => $min, 'max' => $max, 'step' => $step, 'required' => $required];
    }

    /**
     * @param  list<string|null>  $sexes
     */
    private function calfDescription(array $sexes): string
    {
        if (count($sexes) > 1) {
            $females = count(array_filter($sexes, fn (?string $sex): bool => $sex === 'female'));
            $males = count(array_filter($sexes, fn (?string $sex): bool => $sex === 'male'));

            return match (true) {
                $females + $males === 0 => count($sexes).' crías (gemelos)',
                $females === count($sexes) => count($sexes).' hembras',
                $males === count($sexes) => count($sexes).' machos',
                default => $females.' hembra'.($females === 1 ? '' : 's').' y '.$males.' macho'.($males === 1 ? '' : 's'),
            };
        }

        return match ($sexes[0] ?? null) {
            'female' => 'una hembra',
            'male' => 'un macho',
            default => 'una cría',
        };
    }

    private function animalLabel(Animal $animal): string
    {
        return trim($animal->ear_tag.($animal->name ? ' · '.$animal->name : ''));
    }

    private function dateText(CarbonImmutable $date): string
    {
        return match ((int) $date->diffInDays($this->today)) {
            0 => 'hoy',
            1 => 'ayer',
            2 => 'antier',
            default => 'el '.$date->locale('es')->translatedFormat('j \\d\\e F'),
        };
    }

    private function numberText(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }
}
