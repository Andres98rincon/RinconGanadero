<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Operación enviada desde un dispositivo que trabajó sin conexión.
 *
 * @property string $id UUID generado en el dispositivo
 */
class OfflineSyncOperation extends Model
{
    use HasUuids;

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SYNCED = 'synced';

    public const STATUS_INVALID = 'invalid';

    public const STATUS_DENIED = 'denied';

    public const STATUS_CONFLICT = 'conflict';

    public const RESOLUTION_KEPT_SERVER = 'kept_server';

    public const RESOLUTION_APPLIED_DEVICE = 'applied_device';

    protected $fillable = [
        'id',
        'user_id',
        'device_id',
        'farm_id',
        'route_name',
        'method',
        'status',
        'response_status',
        'resource_id',
        'message',
        'payload',
        'server_values',
        'captured_at',
        'resolution',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'server_values' => 'array',
            'captured_at' => 'datetime',
            'resolved_at' => 'datetime',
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
