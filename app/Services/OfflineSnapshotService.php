<?php

namespace App\Services;

use App\Http\Controllers\AnimalEventController;
use App\Models\Animal;
use App\Models\AnimalEvent;
use App\Models\AnimalMovement;
use App\Models\Breed;
use App\Models\Farm;
use App\Models\FarmLandmark;
use App\Models\Paddock;
use App\Models\ReproductiveEvent;
use App\Models\Species;
use App\Models\User;
use App\Services\Geospatial\SatelliteMapService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Datos de una finca para trabajar sin conexión.
 *
 * Solo viaja lo necesario para consultar y editar en campo. Con «since» se envían únicamente
 * los registros cambiados desde la última descarga, más la lista completa de ids vigentes para
 * que el dispositivo borre lo que se eliminó, se vendió o se trasladó a otra finca.
 */
class OfflineSnapshotService
{
    /** Ventana de historial que se guarda en el dispositivo. */
    public const HISTORY_DAYS = 400;

    /** Permisos que el dispositivo necesita para mostrar u ocultar acciones sin conexión. */
    private const CLIENT_PERMISSIONS = [
        'animals.view', 'animals.create', 'animals.update', 'weights.create', 'milk-production.create',
        'reproduction.create', 'animal-movements.create', 'finance.view', 'finance.transactions.create', 'farm-maps.manage',
    ];

    private const ANIMAL_FIELDS = [
        'id', 'farm_id', 'paddock_id', 'ear_tag', 'name', 'species', 'breed_id', 'sex', 'identification_method',
        'microchip', 'registration_number', 'birth_date', 'birth_weight_kg', 'color', 'markings', 'purpose', 'status',
        'reproductive_status', 'expected_calving_date', 'location', 'dam_id', 'sire_id', 'acquisition_type',
        'acquisition_date', 'acquisition_cost', 'supplier_name', 'current_weight_kg', 'last_weighed_at',
        'health_notes', 'notes', 'updated_at',
    ];

    public function __construct(private SatelliteMapService $satelliteMaps) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, Farm $farm, ?CarbonInterface $since): array
    {
        $serverTime = now();
        $historyFrom = today()->subDays(self::HISTORY_DAYS)->toDateString();
        $changed = fn (Builder $query, string $column = 'updated_at'): Builder => $since === null ? $query : $query->where($column, '>', $since);

        $animals = $changed(Animal::query()->where('farm_id', $farm->id))
            ->with(['media' => fn ($query) => $query->where('collection_name', 'photo'), 'breed:id,name'])
            ->get(self::ANIMAL_FIELDS)
            ->map(fn (Animal $animal): array => [
                ...$this->row($animal, self::ANIMAL_FIELDS),
                'breed_name' => $animal->breed?->name,
                'photo_url' => $animal->getFirstMediaUrl('photo', 'thumb') ?: null,
            ]);

        $animalIds = Animal::query()->where('farm_id', $farm->id)->pluck('id');
        $farmAnimals = fn (Builder $query): Builder => $query->whereIn('animal_id', Animal::query()->select('id')->where('farm_id', $farm->id));

        return [
            'farm_id' => $farm->id,
            'server_time' => $serverTime->toIso8601String(),
            'full' => $since === null,
            'permissions' => array_values(array_filter(self::CLIENT_PERMISSIONS, fn (string $permission): bool => $user->can($permission))),
            'farm' => [
                ...$farm->only(['id', 'code', 'name', 'municipality', 'province', 'area_hectares', 'boundary_area_m2', 'boundary_perimeter_m']),
                'latitude' => $this->plain($farm->latitude),
                'longitude' => $this->plain($farm->longitude),
                'boundary' => $farm->boundary_geojson,
            ],
            'paddocks' => $changed(Paddock::query()->where('farm_id', $farm->id))
                ->get($fields = ['id', 'farm_id', 'code', 'name', 'area_hectares', 'capacity', 'color', 'status', 'latitude', 'longitude', 'boundary_geojson', 'boundary_area_m2', 'updated_at'])
                ->map(fn (Paddock $paddock): array => $this->row($paddock, $fields)),
            'landmarks' => $changed(FarmLandmark::query()->where('farm_id', $farm->id))
                ->get($fields = ['id', 'farm_id', 'paddock_id', 'type', 'name', 'latitude', 'longitude', 'geometry_geojson', 'length_m', 'area_m2', 'notes', 'updated_at'])
                ->map(fn (FarmLandmark $landmark): array => $this->row($landmark, $fields)),
            'animals' => $animals,
            'events' => $changed($farmAnimals(AnimalEvent::query()))
                ->whereDate('event_date', '>=', $historyFrom)
                ->get($fields = ['id', 'animal_id', 'event_type', 'event_date', 'title', 'description', 'weight_kg', 'cost', 'due_date'])
                ->map(fn (AnimalEvent $event): array => $this->row($event, $fields)),
            'reproductive_events' => $changed($farmAnimals(ReproductiveEvent::query()))
                ->whereDate('event_date', '>=', $historyFrom)
                ->get($fields = ['id', 'animal_id', 'event_type', 'event_date', 'sire_name', 'diagnosis_result', 'expected_calving_date', 'notes'])
                ->map(fn (ReproductiveEvent $event): array => $this->row($event, $fields)),
            'movements' => $changed($farmAnimals(AnimalMovement::query()))
                ->whereDate('movement_date', '>=', $historyFrom)
                ->get($fields = ['id', 'animal_id', 'movement_type', 'movement_date', 'from_farm_name', 'to_farm_name', 'from_location', 'to_location', 'notes'])
                ->map(fn (AnimalMovement $movement): array => $this->row($movement, $fields)),
            'current_ids' => [
                'animals' => $animalIds,
                'paddocks' => Paddock::query()->where('farm_id', $farm->id)->pluck('id'),
                'landmarks' => FarmLandmark::query()->where('farm_id', $farm->id)->pluck('id'),
            ],
            'catalogs' => $since === null ? $this->catalogs() : null,
            'map' => $since === null ? $this->mapPackage($farm) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function catalogs(): array
    {
        return [
            'species' => Species::options(),
            'breeds' => Breed::query()->orderBy('name')->get(['id', 'name', 'species']),
            'statuses' => Animal::STATUSES,
            'event_types' => AnimalEventController::fieldLogTypes(),
            'reproductive_types' => ReproductiveEvent::TYPES,
            'landmark_types' => FarmLandmark::TYPES,
            'landmark_geometries' => FarmLandmark::TYPE_GEOMETRIES,
        ];
    }

    /**
     * Capa Sentinel-2 2016 (CC BY 4.0, permite almacenar teselas) y el recuadro de la finca para
     * descargarla hasta su zoom nativo. Los linderos y potreros viajan como vectores.
     *
     * @return array<string, mixed>|null
     */
    private function mapPackage(Farm $farm): ?array
    {
        $layer = collect($this->satelliteMaps->baseLayers())->firstWhere('key', 'satellite');
        $points = collect($this->coordinatesOf($farm->boundary_geojson));

        if ($points->isEmpty() && $farm->latitude !== null && $farm->longitude !== null) {
            $points = collect([[(float) $farm->longitude, (float) $farm->latitude]]);
        }

        if ($layer === null || $points->isEmpty()) {
            return null;
        }

        $padding = 0.004;

        return [
            'tile_url' => $layer['url'],
            'attribution' => $layer['attribution'],
            'license' => $layer['license'],
            'min_zoom' => 12,
            'max_zoom' => $layer['max_native_zoom'],
            'bbox' => [
                round($points->min(0) - $padding, 6),
                round($points->min(1) - $padding, 6),
                round($points->max(0) + $padding, 6),
                round($points->max(1) + $padding, 6),
            ],
        ];
    }

    /**
     * @return list<array{0: float, 1: float}>
     */
    private function coordinatesOf(mixed $geometry): array
    {
        if (! is_array($geometry)) {
            return [];
        }

        if (isset($geometry['coordinates'])) {
            $geometry = $geometry['coordinates'];
        } elseif (isset($geometry['geometry'])) {
            return $this->coordinatesOf($geometry['geometry']);
        }

        if (count($geometry) >= 2 && is_numeric($geometry[0] ?? null) && is_numeric($geometry[1] ?? null)) {
            return [[(float) $geometry[0], (float) $geometry[1]]];
        }

        return array_merge(...array_map(fn (mixed $part): array => $this->coordinatesOf($part), array_values($geometry)) ?: [[]]);
    }

    /**
     * @param  array<int, string>  $fields
     * @return array<string, mixed>
     */
    private function row(Model $model, array $fields): array
    {
        return collect($fields)->mapWithKeys(fn (string $field): array => [
            $field => $field === 'updated_at' ? $model->updated_at?->toIso8601String() : $this->plain($model->getAttribute($field)),
        ])->all();
    }

    private function plain(mixed $value): mixed
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('H:i:s') === '00:00:00' ? $value->toDateString() : $value->toIso8601String();
        }

        return $value;
    }

    public static function parseSince(?string $since): ?Carbon
    {
        if (blank($since)) {
            return null;
        }

        try {
            return Carbon::parse($since);
        } catch (\Throwable) {
            return null;
        }
    }
}
