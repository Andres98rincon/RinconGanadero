<?php

namespace App\Models;

use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cupón de descuento: porcentaje o valor fijo, con vigencia, cupo de usos y opcionalmente solo para un plan o un cliente.
 *
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    public const TYPES = ['percent' => 'Porcentaje', 'fixed' => 'Valor fijo'];

    protected $fillable = [
        'code', 'description', 'discount_type', 'discount_value', 'plan_id', 'tenant_id',
        'starts_at', 'ends_at', 'max_redemptions', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_redemptions' => 'integer',
            'redemptions_count' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtoupper(trim($value)));
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public static function findByCode(?string $code): ?self
    {
        $code = mb_strtoupper(trim((string) $code));

        return $code === '' ? null : static::query()->where('code', $code)->first();
    }

    /** Motivo por el que no se puede usar con este plan y cliente, o null si es válido. */
    public function rejectionReason(Plan $plan, Tenant $tenant): ?string
    {
        return match (true) {
            ! $this->is_active => 'El cupón no está activo.',
            $this->starts_at?->isFuture() === true => 'El cupón todavía no está vigente.',
            $this->ends_at?->isPast() === true => 'El cupón ya venció.',
            $this->max_redemptions !== null && $this->redemptions_count >= $this->max_redemptions => 'El cupón ya alcanzó su número máximo de usos.',
            $this->plan_id !== null && $this->plan_id !== $plan->getKey() => 'El cupón no aplica para el plan '.$plan->name.'.',
            $this->tenant_id !== null && $this->tenant_id !== $tenant->getKey() => 'El cupón no está disponible para tu cuenta.',
            default => null,
        };
    }

    public function discountFor(float $baseAmount): float
    {
        $discount = $this->discount_type === 'percent'
            ? $baseAmount * min(100, (float) $this->discount_value) / 100
            : (float) $this->discount_value;

        return round(min($baseAmount, max(0, $discount)), 2);
    }

    public function summary(): string
    {
        return $this->discount_type === 'percent'
            ? rtrim(rtrim(number_format((float) $this->discount_value, 2, ',', '.'), '0'), ',').' %'
            : '$'.number_format((float) $this->discount_value, 0, ',', '.');
    }
}
