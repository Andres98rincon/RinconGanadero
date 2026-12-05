<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
use Carbon\CarbonImmutable;
use Database\Factories\PaddockFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Paddock extends Model
{
    /** @use HasFactory<PaddockFactory> */
    use HasFactory, LogsActivity, ScopesToAccessibleFarms, SoftDeletes;

    public const STATUSES = [
        'active' => 'Activo',
        'inactive' => 'Inactivo',
    ];

    /** Días de descanso recomendados cuando el potrero no tiene su propia meta. */
    public const DEFAULT_REST_DAYS = 30;

    /** Días máximos de ocupación cuando el potrero no tiene su propio límite. */
    public const DEFAULT_OCCUPATION_DAYS = 5;

    /** Peso de una unidad de gran ganado (UGG), en kg. */
    public const LIVESTOCK_UNIT_KG = 450;

    protected $fillable = [
        'farm_id',
        'code',
        'name',
        'area_hectares',
        'capacity',
        'rest_days_target',
        'max_occupation_days',
        'last_fertilized_at',
        'last_fumigated_at',
        'latitude',
        'longitude',
        'color',
        'boundary_geojson',
        'boundary_area_m2',
        'boundary_outside_farm',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'area_hectares' => 'decimal:2',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'boundary_geojson' => 'array',
            'boundary_area_m2' => 'decimal:2',
            'boundary_outside_farm' => 'boolean',
            'occupied_since' => 'immutable_date',
            'vacated_at' => 'immutable_date',
            'last_fertilized_at' => 'immutable_date',
            'last_fumigated_at' => 'immutable_date',
        ];
    }

    public function getAreaSquareMetersAttribute(): ?float
    {
        return $this->area_hectares === null ? null : (float) $this->area_hectares * 10_000;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['boundary_geojson'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('paddocks');
    }

    /**
     * Hectáreas del potrero: el área registrada o, si no la tiene, la del lindero dibujado en el mapa.
     */
    public function effectiveHectares(): ?float
    {
        if ((float) $this->area_hectares > 0) {
            return (float) $this->area_hectares;
        }

        return (float) $this->boundary_area_m2 > 0 ? (float) $this->boundary_area_m2 / 10_000 : null;
    }

    /**
     * Carga animal: animales y unidades de gran ganado (450 kg) por hectárea.
     *
     * @return array{animals_per_hectare: float|null, units_per_hectare: float|null}
     */
    public function stockingRate(int $animals, ?float $totalWeightKg): array
    {
        $hectares = $this->effectiveHectares();

        if ($hectares === null) {
            return ['animals_per_hectare' => null, 'units_per_hectare' => null];
        }

        return [
            'animals_per_hectare' => $animals / $hectares,
            'units_per_hectare' => $totalWeightKg > 0 ? $totalWeightKg / self::LIVESTOCK_UNIT_KG / $hectares : null,
        ];
    }

    /**
     * Estado de rotación según los animales activos y las fechas de entrada y salida.
     *
     * @return array{state: string, label: string, tone: string, days: int|null, target: int|null, progress: int|null, date: CarbonImmutable|null}
     */
    public function rotationStatus(int $activeAnimals, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();

        if ($this->status !== 'active') {
            return ['state' => 'inactive', 'label' => 'Inactivo', 'tone' => 'gray', 'days' => null, 'target' => null, 'progress' => null, 'date' => null];
        }

        if ($activeAnimals > 0) {
            $limit = $this->max_occupation_days ?: self::DEFAULT_OCCUPATION_DAYS;
            $days = $this->occupied_since ? (int) $this->occupied_since->diffInDays($today) : null;
            $isOverdue = $days !== null && $days > $limit;

            return [
                'state' => $isOverdue ? 'overdue' : 'occupied',
                'label' => $isOverdue ? 'Rotar animales' : 'En pastoreo',
                'tone' => $isOverdue ? 'red' : 'blue',
                'days' => $days,
                'target' => $limit,
                'progress' => $days === null ? null : min(100, (int) round($days / $limit * 100)),
                'date' => $this->occupied_since?->addDays($limit),
            ];
        }

        if ($this->vacated_at === null) {
            return ['state' => 'free', 'label' => 'Libre', 'tone' => 'teal', 'days' => null, 'target' => null, 'progress' => null, 'date' => null];
        }

        $target = $this->rest_days_target ?: self::DEFAULT_REST_DAYS;
        $days = (int) $this->vacated_at->diffInDays($today);
        $isReady = $days >= $target;

        return [
            'state' => $isReady ? 'ready' : 'resting',
            'label' => $isReady ? 'Listo para entrar' : 'En descanso',
            'tone' => $isReady ? 'green' : 'amber',
            'days' => $days,
            'target' => $target,
            'progress' => min(100, (int) round($days / $target * 100)),
            'date' => $this->vacated_at->addDays($target),
        ];
    }

    /**
     * Marca desde cuándo el potrero está ocupado o en descanso cuando entra el primer animal o sale el último.
     */
    public function syncOccupancy(?CarbonImmutable $today = null): void
    {
        $today ??= CarbonImmutable::today();
        $isOccupied = $this->animals()->where('status', 'active')->exists();

        if ($isOccupied && $this->occupied_since === null) {
            $this->forceFill(['occupied_since' => $today, 'vacated_at' => null])->saveQuietly();
        } elseif (! $isOccupied && $this->occupied_since !== null) {
            $this->forceFill(['occupied_since' => null, 'vacated_at' => $today])->saveQuietly();
        }
    }

    public function hasBoundary(): bool
    {
        return is_array($this->boundary_geojson) && $this->boundary_geojson !== [];
    }

    public function landmarks(): HasMany
    {
        return $this->hasMany(FarmLandmark::class);
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    public function animals(): HasMany
    {
        return $this->hasMany(Animal::class);
    }

    public function incomingMovements(): HasMany
    {
        return $this->hasMany(AnimalMovement::class, 'to_paddock_id');
    }

    public function outgoingMovements(): HasMany
    {
        return $this->hasMany(AnimalMovement::class, 'from_paddock_id');
    }
}
