<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCoverPhotoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'extensions:jpg,jpeg,png,webp', 'max:8192'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.required' => 'Elige una foto para la portada.',
            'photo.image' => 'El archivo seleccionado debe ser una imagen.',
            'photo.mimes' => 'La foto debe estar en formato JPG, PNG o WEBP.',
            'photo.extensions' => 'La foto debe estar en formato JPG, PNG o WEBP.',
            'photo.max' => 'La foto no puede pesar más de 8 MB.',
            'photo.uploaded' => 'No se pudo subir la foto. Inténtalo de nuevo.',
        ];
    }
}
