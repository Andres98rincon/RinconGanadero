<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de cada consulta a un servicio geoespacial externo (catastro, relieve, suelos, OSM).
 */
class GeospatialQueryLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'farm_id',
        'provider',
        'operation',
        'parameters',
        'successful',
        'from_cache',
        'result_count',
        'duration_ms',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'parameters' => 'array',
            'successful' => 'boolean',
            'from_cache' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }
}
