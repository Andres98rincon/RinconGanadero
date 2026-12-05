<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Services\VeterinaryDoseCalculator;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MedicationDoseController extends Controller
{
    /** Días sin ordeño a partir de los cuales ya no se considera que la vaca está lactando. */
    private const RECENT_MILKING_DAYS = 15;

    public function index(Request $request, VeterinaryDoseCalculator $calculator): View
    {
        $input = $request->validate([
            'animal_id' => ['nullable', 'integer', Rule::exists('animals', 'id')->where('status', 'active')->whereNull('deleted_at')],
            'medication' => ['nullable', Rule::in([...array_keys(VeterinaryDoseCalculator::MEDICATIONS), VeterinaryDoseCalculator::CUSTOM])],
            'weight_kg' => ['nullable', 'numeric', 'min:1', 'max:2000'],
            'custom_name' => ['nullable', 'string', 'max:80'],
            'concentration_mg_ml' => ['nullable', 'required_if:medication,custom', 'numeric', 'min:0.01', 'max:100000'],
            'dose_mg_kg' => ['nullable', 'required_if:medication,custom', 'numeric', 'min:0.001', 'max:1000'],
        ]);

        $animal = isset($input['animal_id'])
            ? Animal::query()->with('farm:id,name')->findOrFail($input['animal_id'])
            : null;
        $weightKg = isset($input['weight_kg']) ? (float) $input['weight_kg'] : ($animal?->current_weight_kg ? (float) $animal->current_weight_kg : null);
        $animalState = $animal ? $this->animalState($animal) : [];
        $result = null;

        if (isset($input['medication']) && $weightKg) {
            $result = $calculator->calculate($input['medication'], $weightKg, [
                'name' => $input['custom_name'] ?? null,
                'concentration_mg_ml' => $input['concentration_mg_ml'] ?? null,
                'dose_mg_kg' => $input['dose_mg_kg'] ?? null,
            ], $animalState);
        }

        return view('medications.dose', [
            'input' => $input,
            'animal' => $animal,
            'animalState' => $animalState,
            'weightKg' => $weightKg,
            'result' => $result,
            'calculator' => $calculator,
            'medicationsByCategory' => $calculator->medicationsByCategory(),
            'animals' => Animal::query()
                ->where('status', 'active')
                ->orderByRaw('COALESCE(name, ear_tag)')
                ->get(['id', 'ear_tag', 'name', 'sex', 'current_weight_kg']),
        ]);
    }

    /**
     * @return array{is_lactating: bool, is_pregnant: bool}
     */
    private function animalState(Animal $animal): array
    {
        $isFemale = $animal->sex === 'female';

        return [
            'is_lactating' => $isFemale && ($animal->reproductive_status === 'lactating'
                || $animal->productionRecords()->where('record_date', '>=', today()->subDays(self::RECENT_MILKING_DAYS))->exists()),
            'is_pregnant' => $isFemale && $animal->reproductive_status === 'pregnant',
        ];
    }
}
