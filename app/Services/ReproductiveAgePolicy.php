<?php

namespace App\Services;

use App\Models\Animal;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Edades mínimas tolerables (en meses) para eventos reproductivos y ordeño según la especie.
 * Son límites conservadores: por debajo de ellos el registro es casi con certeza un error de captura.
 */
class ReproductiveAgePolicy
{
    /**
     * @var array<string, array{heat: int, service: int, pregnancy_diagnosis: int, abortion: int, calving: int, milking: int}>
     */
    public const MINIMUM_AGE_MONTHS = [
        'bovine' => ['heat' => 8, 'service' => 10, 'pregnancy_diagnosis' => 11, 'abortion' => 11, 'calving' => 18, 'milking' => 18],
        'buffalo' => ['heat' => 12, 'service' => 15, 'pregnancy_diagnosis' => 16, 'abortion' => 16, 'calving' => 25, 'milking' => 25],
        'goat' => ['heat' => 5, 'service' => 7, 'pregnancy_diagnosis' => 8, 'abortion' => 8, 'calving' => 12, 'milking' => 12],
        'sheep' => ['heat' => 5, 'service' => 7, 'pregnancy_diagnosis' => 8, 'abortion' => 8, 'calving' => 12, 'milking' => 12],
        'pig' => ['heat' => 5, 'service' => 7, 'pregnancy_diagnosis' => 8, 'abortion' => 8, 'calving' => 11, 'milking' => 11],
        'horse' => ['heat' => 12, 'service' => 18, 'pregnancy_diagnosis' => 19, 'abortion' => 19, 'calving' => 29, 'milking' => 29],
    ];

    /**
     * @var array<string, string>
     */
    private const ACTION_LABELS = [
        'heat' => 'registrar un celo',
        'service' => 'recibir monta o inseminación',
        'pregnancy_diagnosis' => 'tener un diagnóstico de preñez',
        'abortion' => 'registrar un aborto',
        'calving' => 'parir',
        'milking' => 'ordeñarse',
    ];

    /**
     * Mensaje de error si el animal es demasiado joven para la acción en esa fecha; null si es válido
     * o si no hay fecha de nacimiento con la cual comparar.
     */
    public function violation(Animal $animal, string $action, CarbonInterface|string $onDate): ?string
    {
        $action = in_array($action, ['natural_mating', 'artificial_insemination'], true) ? 'service' : $action;
        $minimumMonths = self::MINIMUM_AGE_MONTHS[$animal->species][$action] ?? null;

        if ($minimumMonths === null || $animal->birth_date === null) {
            return null;
        }

        $date = Carbon::parse($onDate);

        if ($animal->birth_date->copy()->addMonthsNoOverflow($minimumMonths)->lte($date)) {
            return null;
        }

        $ageMonths = max(0, (int) floor($animal->birth_date->diffInMonths($date)));

        return sprintf(
            '%s tenía %d %s en esa fecha. Para %s se requiere una edad mínima de %d meses.',
            $animal->name ?: $animal->ear_tag,
            $ageMonths,
            $ageMonths === 1 ? 'mes' : 'meses',
            self::ACTION_LABELS[$action],
            $minimumMonths,
        );
    }
}
