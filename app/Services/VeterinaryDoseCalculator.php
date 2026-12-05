<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Calcula el volumen a aplicar de medicamentos bovinos de uso común según el peso del animal.
 *
 * Fórmula: volumen (ml) = peso (kg) × dosis (mg/kg) ÷ concentración (mg/ml).
 * Los valores son referencias de etiqueta típicas en Colombia; cada producto comercial manda
 * y el veterinario debe confirmar la indicación, la vía y el tiempo de retiro.
 */
class VeterinaryDoseCalculator
{
    public const CUSTOM = 'custom';

    public const CATEGORIES = [
        'parasites' => ['label' => 'Purga y parásitos', 'icon' => '🪱'],
        'fever' => ['label' => 'Fiebre, dolor e inflamación', 'icon' => '🌡️'],
        'antibiotic' => ['label' => 'Infecciones (antibiótico)', 'icon' => '💉'],
    ];

    /**
     * Catálogo de referencia. Las dosis y retiros corresponden a presentaciones habituales;
     * siempre se debe verificar la etiqueta del producto comprado.
     *
     * @var array<string, array{name: string, active_ingredient: string, category: string, concentration_mg_ml: float, dose_mg_kg: float, route: string, rule_of_thumb: string, meat_withdrawal_days: int, milk_withdrawal_hours: int|null, max_ml_per_site: float|null, uses: string, warnings: list<string>, avoid_in_pregnancy: bool}>
     */
    public const MEDICATIONS = [
        'ivermectin_1' => [
            'name' => 'Ivermectina 1 %',
            'active_ingredient' => 'Ivermectina 10 mg/ml',
            'category' => 'parasites',
            'concentration_mg_ml' => 10.0,
            'dose_mg_kg' => 0.2,
            'route' => 'Subcutánea, detrás de la paleta',
            'rule_of_thumb' => '1 ml por cada 50 kg',
            'meat_withdrawal_days' => 35,
            'milk_withdrawal_hours' => null,
            'max_ml_per_site' => 10.0,
            'uses' => 'Nuches, garrapata, piojos, sarna y gusanos redondos (purga interna y externa).',
            'warnings' => ['No usar en vacas lactando cuya leche sea para consumo humano.', 'No aplicar a novillas lecheras en los 28 días antes del parto.'],
            'avoid_in_pregnancy' => false,
        ],
        'ivermectin_315' => [
            'name' => 'Ivermectina 3,15 % (larga acción)',
            'active_ingredient' => 'Ivermectina 31,5 mg/ml',
            'category' => 'parasites',
            'concentration_mg_ml' => 31.5,
            'dose_mg_kg' => 0.63,
            'route' => 'Subcutánea, detrás de la paleta',
            'rule_of_thumb' => '1 ml por cada 50 kg',
            'meat_withdrawal_days' => 122,
            'milk_withdrawal_hours' => null,
            'max_ml_per_site' => 10.0,
            'uses' => 'Control prolongado de garrapata, nuche y gusanos en ganado de carne.',
            'warnings' => ['No usar en vacas lactando ni en hembras lecheras próximas al parto.', 'Retiro de carne muy largo: no aplicar a animales que salen pronto a venta o sacrificio.'],
            'avoid_in_pregnancy' => false,
        ],
        'doramectin_1' => [
            'name' => 'Doramectina 1 %',
            'active_ingredient' => 'Doramectina 10 mg/ml',
            'category' => 'parasites',
            'concentration_mg_ml' => 10.0,
            'dose_mg_kg' => 0.2,
            'route' => 'Subcutánea o intramuscular',
            'rule_of_thumb' => '1 ml por cada 50 kg',
            'meat_withdrawal_days' => 35,
            'milk_withdrawal_hours' => null,
            'max_ml_per_site' => 10.0,
            'uses' => 'Gusanos gastrointestinales y pulmonares, nuches, garrapata y sarna.',
            'warnings' => ['No usar en vacas lactando cuya leche sea para consumo humano.'],
            'avoid_in_pregnancy' => false,
        ],
        'albendazole_10' => [
            'name' => 'Albendazol 10 %',
            'active_ingredient' => 'Albendazol 100 mg/ml (oral)',
            'category' => 'parasites',
            'concentration_mg_ml' => 100.0,
            'dose_mg_kg' => 7.5,
            'route' => 'Oral, con pistola dosificadora',
            'rule_of_thumb' => '7,5 ml por cada 100 kg (10 ml/100 kg si hay fasciola)',
            'meat_withdrawal_days' => 14,
            'milk_withdrawal_hours' => 72,
            'max_ml_per_site' => null,
            'uses' => 'Purga oral contra gusanos redondos, tenias y fasciola adulta.',
            'warnings' => ['No dar en los primeros 45 días de gestación.', 'Agitar bien antes de usar.'],
            'avoid_in_pregnancy' => true,
        ],
        'dipyrone_50' => [
            'name' => 'Dipirona (metamizol) 50 %',
            'active_ingredient' => 'Metamizol sódico 500 mg/ml',
            'category' => 'fever',
            'concentration_mg_ml' => 500.0,
            'dose_mg_kg' => 25.0,
            'route' => 'Intramuscular profunda o intravenosa lenta',
            'rule_of_thumb' => '1 ml por cada 20 kg',
            'meat_withdrawal_days' => 12,
            'milk_withdrawal_hours' => 96,
            'max_ml_per_site' => 20.0,
            'uses' => 'Baja la fiebre y calma el dolor y los cólicos.',
            'warnings' => ['La vía intravenosa debe ser muy lenta.', 'Si la fiebre sigue después de 24 horas, llame al veterinario: puede ser una infección.'],
            'avoid_in_pregnancy' => false,
        ],
        'flunixin_5' => [
            'name' => 'Flunixin meglumine 5 %',
            'active_ingredient' => 'Flunixin 50 mg/ml',
            'category' => 'fever',
            'concentration_mg_ml' => 50.0,
            'dose_mg_kg' => 2.2,
            'route' => 'Intravenosa',
            'rule_of_thumb' => '2 ml por cada 45 kg',
            'meat_withdrawal_days' => 4,
            'milk_withdrawal_hours' => 36,
            'max_ml_per_site' => null,
            'uses' => 'Fiebre, inflamación y dolor (neumonía, mastitis, cojeras).',
            'warnings' => ['No aplicar más de 3 días seguidos.', 'No aplicar intramuscular: deja lesiones en la carne.', 'No usar en las 48 horas antes del parto esperado.'],
            'avoid_in_pregnancy' => true,
        ],
        'meloxicam_2' => [
            'name' => 'Meloxicam 2 %',
            'active_ingredient' => 'Meloxicam 20 mg/ml',
            'category' => 'fever',
            'concentration_mg_ml' => 20.0,
            'dose_mg_kg' => 0.5,
            'route' => 'Subcutánea o intravenosa, dosis única',
            'rule_of_thumb' => '2,5 ml por cada 100 kg',
            'meat_withdrawal_days' => 15,
            'milk_withdrawal_hours' => 120,
            'max_ml_per_site' => null,
            'uses' => 'Inflamación, dolor y fiebre; apoyo en diarreas y problemas respiratorios.',
            'warnings' => ['No usar en animales deshidratados o con problemas de riñón.'],
            'avoid_in_pregnancy' => false,
        ],
        'oxytetracycline_la_20' => [
            'name' => 'Oxitetraciclina L.A. 20 %',
            'active_ingredient' => 'Oxitetraciclina 200 mg/ml',
            'category' => 'antibiotic',
            'concentration_mg_ml' => 200.0,
            'dose_mg_kg' => 20.0,
            'route' => 'Intramuscular profunda',
            'rule_of_thumb' => '1 ml por cada 10 kg',
            'meat_withdrawal_days' => 28,
            'milk_withdrawal_hours' => null,
            'max_ml_per_site' => 10.0,
            'uses' => 'Neumonía, pododermatitis, anaplasma y otras infecciones sensibles. Solo con indicación veterinaria.',
            'warnings' => ['No usar en vacas lactando cuya leche sea para consumo humano.', 'Repartir el volumen en varios sitios: máximo 10 ml por punto.'],
            'avoid_in_pregnancy' => false,
        ],
    ];

    /**
     * @param  array{concentration_mg_ml?: float|int|string|null, dose_mg_kg?: float|int|string|null, name?: string|null}  $customProduct
     * @param  array{is_lactating?: bool, is_pregnant?: bool}  $animalState
     * @return array{key: string, name: string, weight_kg: float, total_mg: float, volume_ml: float, sites: int, ml_per_site: float, concentration_mg_ml: float, dose_mg_kg: float, route: string|null, rule_of_thumb: string|null, uses: string|null, warnings: list<string>, alerts: list<string>, blocked: bool, meat_withdrawal_until: Carbon|null, milk_withdrawal_until: Carbon|null, meat_withdrawal_days: int|null, milk_withdrawal_hours: int|null, forbidden_in_lactation: bool, category: string|null}
     */
    public function calculate(string $medicationKey, float $weightKg, array $customProduct = [], array $animalState = [], ?Carbon $appliedOn = null): array
    {
        if ($weightKg <= 0) {
            throw new InvalidArgumentException('El peso debe ser mayor que cero.');
        }

        $appliedOn ??= today();
        $medication = $this->medication($medicationKey, $customProduct);
        $totalMilligrams = $weightKg * $medication['dose_mg_kg'];
        $volumeMilliliters = round($totalMilligrams / $medication['concentration_mg_ml'], 1);
        $maximumPerSite = $medication['max_ml_per_site'];
        $sites = $maximumPerSite ? max(1, (int) ceil($volumeMilliliters / $maximumPerSite)) : 1;
        $forbiddenInLactation = $medicationKey !== self::CUSTOM && $medication['milk_withdrawal_hours'] === null;

        $alerts = [];
        $blocked = false;

        if (($animalState['is_lactating'] ?? false) && $forbiddenInLactation) {
            $alerts[] = 'Este animal tiene ordeños recientes: '.$medication['name'].' no se debe usar en vacas lactando.';
            $blocked = true;
        } elseif (($animalState['is_lactating'] ?? false) && $medication['milk_withdrawal_hours']) {
            $alerts[] = 'Vaca en ordeño: descarte la leche durante '.$this->hoursLabel($medication['milk_withdrawal_hours']).'.';
        }

        if (($animalState['is_pregnant'] ?? false) && $medication['avoid_in_pregnancy']) {
            $alerts[] = 'Animal preñado: revise con el veterinario antes de aplicar este producto.';
        }

        if ($sites > 1) {
            $alerts[] = "Reparta el volumen en {$sites} sitios de aplicación distintos.";
        }

        return [
            'key' => $medicationKey,
            'name' => $medication['name'],
            'category' => $medication['category'],
            'weight_kg' => $weightKg,
            'total_mg' => round($totalMilligrams, 1),
            'volume_ml' => $volumeMilliliters,
            'sites' => $sites,
            'ml_per_site' => round($volumeMilliliters / $sites, 1),
            'concentration_mg_ml' => $medication['concentration_mg_ml'],
            'dose_mg_kg' => $medication['dose_mg_kg'],
            'route' => $medication['route'],
            'rule_of_thumb' => $medication['rule_of_thumb'],
            'uses' => $medication['uses'],
            'warnings' => $medication['warnings'],
            'alerts' => $alerts,
            'blocked' => $blocked,
            'forbidden_in_lactation' => $forbiddenInLactation,
            'meat_withdrawal_days' => $medication['meat_withdrawal_days'],
            'milk_withdrawal_hours' => $medication['milk_withdrawal_hours'],
            'meat_withdrawal_until' => $medication['meat_withdrawal_days'] !== null ? $appliedOn->copy()->addDays($medication['meat_withdrawal_days']) : null,
            'milk_withdrawal_until' => $medication['milk_withdrawal_hours'] !== null ? $appliedOn->copy()->addHours($medication['milk_withdrawal_hours']) : null,
        ];
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    public function medicationsByCategory(): array
    {
        $grouped = [];

        foreach (self::MEDICATIONS as $key => $medication) {
            $grouped[$medication['category']][$key] = $medication;
        }

        return $grouped;
    }

    public function hoursLabel(int $hours): string
    {
        return $hours % 24 === 0 ? ($hours / 24).' días' : $hours.' horas';
    }

    /**
     * @param  array{concentration_mg_ml?: float|int|string|null, dose_mg_kg?: float|int|string|null, name?: string|null}  $customProduct
     * @return array{name: string, category: string|null, concentration_mg_ml: float, dose_mg_kg: float, route: string|null, rule_of_thumb: string|null, meat_withdrawal_days: int|null, milk_withdrawal_hours: int|null, max_ml_per_site: float|null, uses: string|null, warnings: list<string>, avoid_in_pregnancy: bool}
     */
    private function medication(string $medicationKey, array $customProduct): array
    {
        if ($medicationKey === self::CUSTOM) {
            $concentration = (float) ($customProduct['concentration_mg_ml'] ?? 0);
            $dose = (float) ($customProduct['dose_mg_kg'] ?? 0);

            if ($concentration <= 0 || $dose <= 0) {
                throw new InvalidArgumentException('Indique la concentración y la dosis del producto.');
            }

            return [
                'name' => filled($customProduct['name'] ?? null) ? (string) $customProduct['name'] : 'Producto personalizado',
                'category' => null,
                'concentration_mg_ml' => $concentration,
                'dose_mg_kg' => $dose,
                'route' => null,
                'rule_of_thumb' => null,
                'meat_withdrawal_days' => null,
                'milk_withdrawal_hours' => null,
                'max_ml_per_site' => null,
                'uses' => null,
                'warnings' => ['Confirme en la etiqueta la vía de aplicación y los tiempos de retiro de carne y leche.'],
                'avoid_in_pregnancy' => false,
            ];
        }

        if (! array_key_exists($medicationKey, self::MEDICATIONS)) {
            throw new InvalidArgumentException('Medicamento desconocido.');
        }

        return self::MEDICATIONS[$medicationKey];
    }
}
