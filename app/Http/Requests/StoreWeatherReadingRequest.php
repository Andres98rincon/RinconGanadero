<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWeatherReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'farm_id' => [
                'required',
                'integer',
                Rule::exists('farms', 'id')->where(fn ($query) => $query
                    ->whereNull('deleted_at')
                    ->whereIn('id', $this->user()->accessibleFarmIdsQuery())),
            ],
            'observed_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toDateTimeString()],
            'temperature_c' => ['required', 'numeric', 'between:-20,60'],
            'relative_humidity' => ['nullable', 'integer', 'between:0,100'],
            'precipitation_mm' => ['nullable', 'numeric', 'between:0,500'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'farm_id.required' => 'Selecciona la finca de la medición.',
            'farm_id.exists' => 'La finca no existe o no tienes acceso a ella.',
            'observed_at.required' => 'Indica la fecha y hora de la medición.',
            'observed_at.before_or_equal' => 'La medición no puede tener una fecha futura.',
            'temperature_c.required' => 'Indica la temperatura medida.',
            'temperature_c.between' => 'La temperatura debe estar entre -20 y 60 °C.',
            'relative_humidity.between' => 'La humedad debe estar entre 0 y 100 %.',
            'precipitation_mm.between' => 'La lluvia debe estar entre 0 y 500 mm.',
        ];
    }
}
