<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
use Database\Factories\FarmLandmarkFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class FarmLandmark extends Model implements HasMedia
{
    /** @use HasFactory<FarmLandmarkFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity, ScopesToAccessibleFarms;

    public const MAX_PHOTOS = 6;

    public const TYPES = [
        'water_point' => 'Bebedero',
        'feeder' => 'Comedero',
        'salt_lick' => 'Saladero',
        'corral' => 'Corral',
        'stable' => 'Establo',
        'tank' => 'Tanque',
        'water_source' => 'Fuente de agua',
        'stream' => 'Quebrada',
        'river' => 'Río',
        'electric_fence' => 'Cerca eléctrica',
        'road' => 'Camino',
        'building' => 'Construcción',
        'crop' => 'Cultivo',
        'grazing_zone' => 'Zona de pastoreo',
        'irrigation' => 'Riego',
        'gate' => 'Portón o acceso',
        'other' => 'Otro elemento',
    ];

    /**
     * Geometría sugerida por tipo: punto, línea o polígono.
     */
    public const TYPE_GEOMETRIES = [
        'stream' => 'line',
        'river' => 'line',
        'electric_fence' => 'line',
        'road' => 'line',
        'irrigation' => 'line',
        'building' => 'polygon',
        'crop' => 'polygon',
        'grazing_zone' => 'polygon',
    ];

    protected $fillable = [
        'farm_id',
        'paddock_id',
        'type',
        'name',
        'latitude',
        'longitude',
        'geometry_geojson',
        'length_m',
        'area_m2',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'geometry_geojson' => 'array',
            'length_m' => 'decimal:2',
            'area_m2' => 'decimal:2',
        ];
    }

    public static function geometryFor(string $type): string
    {
        return self::TYPE_GEOMETRIES[$type] ?? 'point';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['geometry_geojson'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('farm-landmarks');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')
            ->useDisk('public')
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->format('webp')
            ->quality(82)
            ->width(480)
            ->height(480)
            ->nonQueued();
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    public function paddock(): BelongsTo
    {
        return $this->belongsTo(Paddock::class);
    }
}
