<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
use Database\Factories\WeatherReadingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WeatherReading extends Model
{
    /** @use HasFactory<WeatherReadingFactory> */
    use HasFactory, ScopesToAccessibleFarms;

    public const SOURCE_FORECAST_SERVICE = 'open-meteo';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCES = [
        self::SOURCE_FORECAST_SERVICE => 'Automático',
        self::SOURCE_MANUAL => 'Medido en finca',
    ];

    protected $fillable = [
        'farm_id',
        'observed_at',
        'temperature_c',
        'relative_humidity',
        'precipitation_mm',
        'wind_speed_kmh',
        'weather_code',
        'source',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'observed_at' => 'datetime',
            'temperature_c' => 'decimal:2',
            'relative_humidity' => 'integer',
            'precipitation_mm' => 'decimal:2',
            'wind_speed_kmh' => 'decimal:1',
            'weather_code' => 'integer',
        ];
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
