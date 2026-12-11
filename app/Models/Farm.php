<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
use Database\Factories\FarmFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Farm extends Model
{
    /** @use HasFactory<FarmFactory> */
    use HasFactory, LogsActivity, ScopesToAccessibleFarms, SoftDeletes;

    public const STATUSES = [
        'active' => 'Activa',
        'inactive' => 'Inactiva',
    ];

    /**
     * Origen del lindero. Ninguno de ellos es un lindero jurídico certificado.
     */
    public const BOUNDARY_SOURCES = [
        'cadastral' => 'Catastro público IGAC',
        'drawn' => 'Dibujado en el mapa',
        'imported' => 'Importado desde GeoJSON',
    ];

    protected static function booted(): void
    {
        static::creating(function (Farm $farm): void {
            $farm->tenant_id ??= auth()->user()?->tenant_id;
        });
    }

    /** Cuenta (cliente) dueña de la finca. */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected $fillable = [
        'code',
        'name',
        'address',
        'municipality',
        'province',
        'latitude',
        'longitude',
        'area_hectares',
        'cadastral_code',
        'cadastral_previous_code',
        'property_registration_number',
        'cadastral_area_m2',
        'boundary_geojson',
        'boundary_source',
        'boundary_area_m2',
        'boundary_perimeter_m',
        'boundary_updated_at',
        'manager_name',
        'phone',
        'email',
        'status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'area_hectares' => 'decimal:4',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'cadastral_area_m2' => 'decimal:2',
            'boundary_geojson' => 'array',
            'boundary_area_m2' => 'decimal:2',
            'boundary_perimeter_m' => 'decimal:2',
            'boundary_updated_at' => 'datetime',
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
            ->useLogName('farms');
    }

    public function animals(): HasMany
    {
        return $this->hasMany(Animal::class);
    }

    public function paddocks(): HasMany
    {
        return $this->hasMany(Paddock::class);
    }

    public function landmarks(): HasMany
    {
        return $this->hasMany(FarmLandmark::class);
    }

    public function weatherReadings(): HasMany
    {
        return $this->hasMany(WeatherReading::class);
    }

    public function hasCoordinates(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    public function hasBoundary(): bool
    {
        return is_array($this->boundary_geojson) && $this->boundary_geojson !== [];
    }

    public function geospatialQueryLogs(): HasMany
    {
        return $this->hasMany(GeospatialQueryLog::class);
    }

    public function animalMovementsFrom(): HasMany
    {
        return $this->hasMany(AnimalMovement::class, 'from_farm_id');
    }

    public function animalMovementsTo(): HasMany
    {
        return $this->hasMany(AnimalMovement::class, 'to_farm_id');
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }
}
