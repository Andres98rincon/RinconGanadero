<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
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

    protected $fillable = [
        'farm_id',
        'code',
        'name',
        'area_hectares',
        'capacity',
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
