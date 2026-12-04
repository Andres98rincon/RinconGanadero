<?php

namespace App\Services\Geospatial;

use App\Models\AnimalMovement;
use App\Models\Farm;
use App\Models\FarmLandmark;
use App\Models\Paddock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Arma los datos del mapa inteligente de una finca a partir de los módulos existentes
 * (fincas, potreros, animales, movimientos e infraestructura) sin duplicar información.
 */
class FarmMapData
{
    public const PADDOCK_COLORS = ['#3f8f46', '#2f7fb5', '#c98a1c', '#8a5cc2', '#d0573a', '#1f9e8f', '#b5469b', '#6b8e23'];

    public function __construct(private GeospatialService $geometry) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Farm $farm): array
    {
        $farm->loadMissing(['landmarks.paddock', 'landmarks.media']);
        $paddocks = $this->paddocks($farm);
        $boundary = $farm->hasBoundary() ? $farm->boundary_geojson : null;
        $measurements = $boundary === null ? null : $this->geometry->measurements($boundary);
        $mappedPaddockArea = $paddocks->sum(fn (array $paddock): float => (float) ($paddock['area_m2'] ?? 0));
        $animals = $paddocks->sum('animals_count');

        return [
            'farm' => [
                'id' => $farm->id,
                'name' => $farm->name,
                'latitude' => $farm->latitude === null ? null : (float) $farm->latitude,
                'longitude' => $farm->longitude === null ? null : (float) $farm->longitude,
                'municipality' => $farm->municipality,
                'province' => $farm->province,
                'registered_area_hectares' => $farm->area_hectares === null ? null : (float) $farm->area_hectares,
                'cadastral_code' => $farm->cadastral_code,
                'cadastral_previous_code' => $farm->cadastral_previous_code,
                'cadastral_area_m2' => $farm->cadastral_area_m2 === null ? null : (float) $farm->cadastral_area_m2,
                'property_registration_number' => $farm->property_registration_number,
            ],
            'boundary' => $boundary === null ? null : [
                'geometry' => $boundary,
                'source' => $farm->boundary_source,
                'source_label' => Farm::BOUNDARY_SOURCES[$farm->boundary_source] ?? 'Sin origen',
                'is_official_reference' => $farm->boundary_source === 'cadastral',
                'updated_at' => $farm->boundary_updated_at?->format('d/m/Y H:i'),
                'measurements' => $measurements,
            ],
            'paddocks' => $paddocks->values()->all(),
            'landmarks' => $farm->landmarks->map(fn (FarmLandmark $landmark): array => $this->landmark($landmark))->values()->all(),
            'stats' => [
                'boundary_area_hectares' => $measurements === null ? null : $measurements['area_hectares'],
                'perimeter_m' => $measurements === null ? null : $measurements['perimeter_m'],
                'paddocks' => $paddocks->count(),
                'mapped_paddocks' => $paddocks->where('has_boundary', true)->count(),
                'mapped_paddock_hectares' => round($mappedPaddockArea / 10_000, 2),
                'mapped_share_percent' => $measurements === null || $measurements['area_m2'] <= 0
                    ? null
                    : round(min(100, $mappedPaddockArea / $measurements['area_m2'] * 100), 1),
                'animals_in_paddocks' => $animals,
                'occupied_paddocks' => $paddocks->where('occupancy_status', 'occupied')->count(),
                'resting_paddocks' => $paddocks->where('occupancy_status', 'resting')->count(),
                'landmarks' => $farm->landmarks->count(),
                'landmarks_by_type' => $farm->landmarks->countBy('type')->all(),
            ],
            'landmark_types' => collect(FarmLandmark::TYPES)->map(fn (string $label, string $type): array => [
                'key' => $type,
                'label' => $label,
                'geometry' => FarmLandmark::geometryFor($type),
            ])->values()->all(),
            'paddock_colors' => self::PADDOCK_COLORS,
        ];
    }

    /**
     * FeatureCollection con lindero, potreros e infraestructura para exportar.
     *
     * @return array{type: string, features: list<array<string, mixed>>}
     */
    public function exportGeoJson(Farm $farm): array
    {
        $data = $this->build($farm);
        $features = [];

        if ($data['boundary'] !== null) {
            $features[] = [
                'type' => 'Feature',
                'geometry' => $data['boundary']['geometry'],
                'properties' => [
                    'layer' => 'lindero',
                    'farm' => $farm->name,
                    'source' => $data['boundary']['source_label'],
                    'cadastral_code' => $farm->cadastral_code,
                    'area_m2' => $data['boundary']['measurements']['area_m2'],
                    'perimeter_m' => $data['boundary']['measurements']['perimeter_m'],
                    'legal_notice' => 'Lindero de referencia. No constituye un levantamiento topográfico ni un lindero jurídico certificado.',
                ],
            ];
        }

        foreach ($data['paddocks'] as $paddock) {
            if ($paddock['geometry'] === null) {
                continue;
            }

            $features[] = [
                'type' => 'Feature',
                'geometry' => $paddock['geometry'],
                'properties' => [
                    'layer' => 'potrero',
                    'code' => $paddock['code'],
                    'name' => $paddock['name'],
                    'color' => $paddock['color'],
                    'area_m2' => $paddock['area_m2'],
                    'capacity' => $paddock['capacity'],
                    'animals' => $paddock['animals_count'],
                    'status' => $paddock['status_label'],
                ],
            ];
        }

        foreach ($data['landmarks'] as $landmark) {
            $features[] = [
                'type' => 'Feature',
                'geometry' => $landmark['geometry'],
                'properties' => [
                    'layer' => 'infraestructura',
                    'type' => $landmark['type_label'],
                    'name' => $landmark['name'],
                    'paddock' => $landmark['paddock'],
                    'notes' => $landmark['notes'],
                ],
            ];
        }

        return ['type' => 'FeatureCollection', 'features' => $features];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function paddocks(Farm $farm): Collection
    {
        $paddocks = Paddock::query()
            ->where('farm_id', $farm->id)
            ->withCount(['animals' => fn ($query) => $query->where('status', 'active')])
            ->orderBy('name')
            ->get();

        $ids = $paddocks->pluck('id');
        $lastEntries = AnimalMovement::query()
            ->whereIn('to_paddock_id', $ids)
            ->selectRaw('to_paddock_id, max(movement_date) as last_date')
            ->groupBy('to_paddock_id')
            ->pluck('last_date', 'to_paddock_id');
        $lastExits = AnimalMovement::query()
            ->whereIn('from_paddock_id', $ids)
            ->selectRaw('from_paddock_id, max(movement_date) as last_date')
            ->groupBy('from_paddock_id')
            ->pluck('last_date', 'from_paddock_id');
        $today = CarbonImmutable::today();

        return $paddocks->values()->map(function (Paddock $paddock, int $index) use ($lastEntries, $lastExits, $today): array {
            $entry = isset($lastEntries[$paddock->id]) ? CarbonImmutable::parse($lastEntries[$paddock->id]) : null;
            $exit = isset($lastExits[$paddock->id]) ? CarbonImmutable::parse($lastExits[$paddock->id]) : null;
            $animals = (int) $paddock->animals_count;
            $occupancy = match (true) {
                $paddock->status !== 'active' => 'inactive',
                $animals > 0 => 'occupied',
                default => 'resting',
            };
            $geometry = $paddock->hasBoundary() ? $paddock->boundary_geojson : null;

            return [
                'id' => $paddock->id,
                'code' => $paddock->code,
                'name' => $paddock->name,
                'color' => $paddock->color ?: self::PADDOCK_COLORS[$index % count(self::PADDOCK_COLORS)],
                'geometry' => $geometry,
                'has_boundary' => $geometry !== null,
                'outside_farm' => (bool) $paddock->boundary_outside_farm,
                'area_m2' => $paddock->boundary_area_m2 === null ? null : (float) $paddock->boundary_area_m2,
                'area_hectares' => $paddock->area_hectares === null ? null : (float) $paddock->area_hectares,
                'capacity' => $paddock->capacity,
                'animals_count' => $animals,
                'load_percent' => $paddock->capacity ? round($animals / $paddock->capacity * 100) : null,
                'status' => $paddock->status,
                'status_label' => Paddock::STATUSES[$paddock->status] ?? $paddock->status,
                'occupancy_status' => $occupancy,
                'last_entry' => $entry?->format('d/m/Y'),
                'last_exit' => $exit?->format('d/m/Y'),
                'occupied_days' => $occupancy === 'occupied' && $entry !== null ? (int) $entry->diffInDays($today) : null,
                'rest_days' => $occupancy === 'resting' && $exit !== null ? (int) $exit->diffInDays($today) : null,
                'latitude' => $paddock->latitude === null ? null : (float) $paddock->latitude,
                'longitude' => $paddock->longitude === null ? null : (float) $paddock->longitude,
                'url' => route('paddocks.edit', $paddock),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function landmark(FarmLandmark $landmark): array
    {
        $geometry = $landmark->geometry_geojson
            ?: ['type' => 'Point', 'coordinates' => [(float) $landmark->longitude, (float) $landmark->latitude]];

        return [
            'id' => $landmark->id,
            'type' => $landmark->type,
            'type_label' => FarmLandmark::TYPES[$landmark->type] ?? $landmark->type,
            'name' => $landmark->name,
            'notes' => $landmark->notes,
            'paddock_id' => $landmark->paddock_id,
            'paddock' => $landmark->paddock?->name,
            'geometry' => $geometry,
            'latitude' => (float) $landmark->latitude,
            'longitude' => (float) $landmark->longitude,
            'length_m' => $landmark->length_m === null ? null : (float) $landmark->length_m,
            'area_m2' => $landmark->area_m2 === null ? null : (float) $landmark->area_m2,
            'photos' => $landmark->getMedia('photos')->map(fn (Media $media): array => [
                'id' => $media->id,
                'url' => $media->getUrl(),
                'thumb' => $media->hasGeneratedConversion('thumb') ? $media->getUrl('thumb') : $media->getUrl(),
            ])->values()->all(),
            'update_url' => route('farms.landmarks.update', [$landmark->farm_id, $landmark]),
            'destroy_url' => route('farms.landmarks.destroy', [$landmark->farm_id, $landmark]),
        ];
    }
}
