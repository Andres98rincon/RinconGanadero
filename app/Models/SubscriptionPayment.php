<?php

namespace App\Models;

use Database\Factories\SubscriptionPaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Pago reportado por un cliente con su comprobante. El superadministrador lo aprueba (se activa o renueva el plan)
 * o lo rechaza indicando el motivo.
 *
 * @property Carbon $paid_on
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $period_starts_at
 * @property Carbon|null $period_ends_at
 */
class SubscriptionPayment extends Model implements HasMedia
{
    /** @use HasFactory<SubscriptionPaymentFactory> */
    use HasFactory, InteractsWithMedia;

    public const METHODS = [
        'nequi' => 'Nequi',
        'daviplata' => 'Daviplata',
        'bank_transfer' => 'Transferencia bancaria',
        'cash' => 'Efectivo',
        'other' => 'Otro',
    ];

    public const STATUSES = ['pending' => 'Por validar', 'approved' => 'Aprobado', 'rejected' => 'Rechazado'];

    protected $fillable = [
        'tenant_id', 'plan_id', 'coupon_id', 'billing_cycle', 'months', 'base_amount', 'discount_amount', 'credit_amount', 'amount',
        'method', 'reference', 'paid_on', 'submitted_by',
    ];

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'credit_amount' => 'decimal:2',
            'amount' => 'decimal:2',
            'months' => 'integer',
            'paid_on' => 'date',
            'reviewed_at' => 'datetime',
            'period_starts_at' => 'datetime',
            'period_ends_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('proof')
            ->useDisk('local')
            ->singleFile()
            ->acceptsMimeTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp']);
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /** Aprueba el pago: activa o renueva el plan de la cuenta y cuenta el uso del cupón. */
    public function approve(User $reviewer, ?string $notes = null): void
    {
        DB::transaction(function () use ($reviewer, $notes): void {
            $payment = static::query()->lockForUpdate()->findOrFail($this->getKey());
            abort_unless($payment->isPending(), 422, 'Este pago ya fue revisado.');

            [$startsAt, $endsAt] = $this->tenant->extendSubscription($this->plan, $this->billing_cycle, $this->months);

            $this->forceFill([
                'status' => 'approved',
                'reviewed_by' => $reviewer->getKey(),
                'reviewed_at' => now(),
                'review_notes' => $notes,
                'period_starts_at' => $startsAt,
                'period_ends_at' => $endsAt,
                'invoice_number' => static::nextInvoiceNumber(),
            ])->save();

            if ($this->coupon_id) {
                Coupon::query()->whereKey($this->coupon_id)->increment('redemptions_count');
            }
        });
    }

    /** Consecutivo de factura de suscripción: FS-000001, FS-000002… Se asigna al aprobar el pago. */
    public static function nextInvoiceNumber(): string
    {
        $last = static::query()->whereNotNull('invoice_number')->lockForUpdate()->orderByDesc('invoice_number')->value('invoice_number');
        $next = $last ? ((int) substr($last, 3)) + 1 : 1;

        return 'FS-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    public function reject(User $reviewer, string $reason): void
    {
        abort_unless($this->isPending(), 422, 'Este pago ya fue revisado.');

        $this->forceFill([
            'status' => 'rejected',
            'reviewed_by' => $reviewer->getKey(),
            'reviewed_at' => now(),
            'review_notes' => $reason,
        ])->save();
    }
}
