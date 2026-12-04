<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesGeometry;
use App\Models\Paddock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Crea un potrero desde el mapa o actualiza su polígono y color.
 */
class SaveMapPaddockRequest extends FormRequest
{
    use ValidatesGeometry;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->decodeGeometryInput();
    }

    /**
     * @return array<string, array<mixed>|string>
     */
    public function rules(): array
    {
        $paddock = $this->route('paddock');
        $creating = ! $paddock instanceof Paddock;

        return [
            'geometry' => ['required', 'array'],
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'code' => [
                $creating ? 'required' : 'sometimes',
                'string',
                'max:40',
                Rule::unique('paddocks', 'code')
                    ->where(fn ($query) => $query->where('farm_id', $this->route('farm')->id))
                    ->ignore($paddock),
            ],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'status' => ['sometimes', Rule::in(array_keys(Paddock::STATUSES))],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'allow_outside' => ['sometimes', 'boolean'],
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
            'geometry.required' => 'Dibuja el polígono del potrero.',
            'name.required' => 'Ponle un nombre al potrero.',
            'code.required' => 'Indica el código del potrero.',
            'code.unique' => 'Ese código ya está registrado en esta finca.',
            'color.regex' => 'El color debe tener el formato #RRGGBB.',
        ];
    }
}
