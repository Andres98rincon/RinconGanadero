<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesGeometry;
use App\Models\FarmLandmark;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Crea o actualiza un elemento de infraestructura: un punto con coordenadas o una línea/polígono en GeoJSON.
 */
class StoreFarmLandmarkRequest extends FormRequest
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
        $landmark = $this->route('landmark');
        $existingPhotos = $landmark instanceof FarmLandmark ? $landmark->getMedia('photos')->count() : 0;
        $removedPhotos = is_array($this->input('remove_photos')) ? count($this->input('remove_photos')) : 0;
        $photoSlots = max(0, FarmLandmark::MAX_PHOTOS - $existingPhotos + $removedPhotos);

        return [
            'type' => ['required', Rule::in(array_keys(FarmLandmark::TYPES))],
            'name' => ['required', 'string', 'max:120'],
            'paddock_id' => [
                'nullable',
                'integer',
                Rule::exists('paddocks', 'id')->where(fn ($query) => $query
                    ->where('farm_id', $this->route('farm')->id)
                    ->whereNull('deleted_at')),
            ],
            'geometry' => ['nullable', 'array'],
            'latitude' => ['required_without:geometry', 'nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['required_without:geometry', 'nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'photos' => ['nullable', 'array', 'max:'.$photoSlots],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
            'redirect_to' => ['nullable', Rule::in(['map'])],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [fn (Validator $validator) => $this->normalizeGeometryAfterValidation($validator, 'any')];
    }

    /**
     * Atributos listos para guardar: el punto de referencia se toma de la geometría cuando existe.
     *
     * @param  callable(array{type: string, coordinates: array<mixed>}): array{latitude: float, longitude: float, length_m: float|null, area_m2: float|null}  $measure
     * @return array<string, mixed>
     */
    public function landmarkAttributes(callable $measure): array
    {
        $attributes = $this->safe()->only(['type', 'name', 'paddock_id', 'latitude', 'longitude', 'notes']);
        $geometry = $this->geometry();

        if ($geometry === null || $geometry['type'] === 'Point') {
            if ($geometry !== null) {
                $attributes['longitude'] = $geometry['coordinates'][0];
                $attributes['latitude'] = $geometry['coordinates'][1];
            }

            return $attributes + ['geometry_geojson' => null, 'length_m' => null, 'area_m2' => null];
        }

        return array_merge($attributes, $measure($geometry), ['geometry_geojson' => $geometry]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.required' => 'Selecciona qué vas a marcar en el mapa.',
            'type.in' => 'Selecciona un tipo de elemento válido.',
            'name.required' => 'Ponle un nombre al elemento.',
            'paddock_id.exists' => 'El potrero no pertenece a esta finca.',
            'latitude.required_without' => 'Haz clic en el mapa para ubicar el punto.',
            'longitude.required_without' => 'Haz clic en el mapa para ubicar el punto.',
            'photos.max' => 'Cada elemento admite máximo '.FarmLandmark::MAX_PHOTOS.' fotos.',
            'photos.*.image' => 'Solo se admiten fotos (JPG, PNG o WebP).',
            'photos.*.max' => 'Cada foto puede pesar máximo 5 MB.',
        ];
    }
}
