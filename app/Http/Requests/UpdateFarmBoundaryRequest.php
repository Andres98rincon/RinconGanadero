<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesGeometry;
use App\Models\Farm;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateFarmBoundaryRequest extends FormRequest
{
    use ValidatesGeometry;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeGeometryInput();

        foreach (['cadastral_code', 'cadastral_previous_code'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => preg_replace('/\D/', '', $this->input($field)) ?: null]);
            }
        }
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'geometry' => ['required', 'array'],
            'source' => ['required', Rule::in(array_keys(Farm::BOUNDARY_SOURCES))],
            'cadastral_code' => ['nullable', 'digits:30', 'required_if:source,cadastral'],
            'cadastral_previous_code' => ['nullable', 'string', 'regex:/^\d{20,30}$/'],
            'cadastral_area_m2' => ['nullable', 'numeric', 'min:0'],
            'property_registration_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9A-Za-z\-\s]+$/'],
            'update_area' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->normalizeGeometryAfterValidation($validator, 'polygon')];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'geometry.required' => 'Dibuja o importa el lindero antes de guardarlo.',
            'geometry.array' => 'El lindero no es un GeoJSON válido.',
            'source.in' => 'Indica de dónde proviene el lindero.',
            'cadastral_code.digits' => 'El número predial nacional debe tener 30 dígitos.',
            'cadastral_code.required_if' => 'Un lindero catastral necesita su número predial nacional.',
            'cadastral_previous_code.regex' => 'El número predial anterior debe tener entre 20 y 30 dígitos.',
            'property_registration_number.regex' => 'La matrícula inmobiliaria solo admite números, letras y guiones.',
        ];
    }
}
