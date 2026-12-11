<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * PQR (petición, queja, reclamo o sugerencia) de un cliente hacia el dueño de la plataforma.
 *
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $closed_at
 */
class SupportTicket extends Model
{
    public const TYPES = [
        'peticion' => 'Petición',
        'queja' => 'Queja',
        'reclamo' => 'Reclamo',
        'sugerencia' => 'Sugerencia',
        'soporte' => 'Soporte técnico',
        'facturacion' => 'Pagos y facturación',
    ];

    public const PRIORITIES = ['baja' => 'Baja', 'normal' => 'Normal', 'alta' => 'Alta'];

    public const STATUSES = [
        'open' => 'Abierto',
        'answered' => 'Respondido',
        'waiting' => 'Esperando respuesta',
        'closed' => 'Cerrado',
    ];

    protected $fillable = ['tenant_id', 'user_id', 'type', 'subject', 'priority'];

    protected $attributes = [
        'status' => 'open',
        'priority' => 'normal',
    ];

    protected function casts(): array
    {
        return [
            'last_activity_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->oldest();
    }

    /** Agrega un mensaje y deja el caso en el estado que corresponde: respondido si escribe soporte, esperando si escribe el cliente. */
    public function addMessage(User $author, string $body, bool $fromStaff): SupportTicketMessage
    {
        $message = $this->messages()->create([
            'user_id' => $author->getKey(),
            'from_staff' => $fromStaff,
            'body' => $body,
        ]);

        $this->forceFill([
            'status' => $fromStaff ? 'answered' : ($this->wasRecentlyCreated ? 'open' : 'waiting'),
            'last_activity_at' => now(),
            'closed_at' => null,
        ])->save();

        return $message;
    }

    public function close(): void
    {
        $this->forceFill(['status' => 'closed', 'closed_at' => now(), 'last_activity_at' => now()])->save();
    }

    /** Número visible del caso, por ejemplo PQR-0042. */
    public function reference(): string
    {
        return 'PQR-'.str_pad((string) $this->getKey(), 4, '0', STR_PAD_LEFT);
    }
}
