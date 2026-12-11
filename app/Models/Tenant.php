<?php

namespace App\Models;

use App\Models\Scopes\FarmAccessScope;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Cuenta de un cliente (ganadero o empresa): sus fincas, usuarios, plan y pagos.
 *
 * Un plan pago sin fecha de vencimiento (current_period_ends_at nulo) no vence: sirve para la cuenta del dueño
 * de la plataforma o para acuerdos especiales.
 *
 * @property Carbon|null $trial_ends_at
 * @property Carbon|null $current_period_ends_at
 */
class Tenant extends Model implements HasMedia
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, InteractsWithMedia, SoftDeletes;

    public const STATUSES = ['active' => 'Activa', 'trial' => 'En prueba', 'suspended' => 'Suspendida'];

    /**
     * Días que una cuenta morosa queda en solo lectura después de la gracia: ve todos sus datos y módulos,
     * pero no puede registrar ni cambiar nada hasta pagar. Después baja al plan gratuito.
     */
    public const READ_ONLY_DAYS = 15;

    public const STATE_LABELS = [
        'free' => 'Plan gratuito',
        'trial' => 'En prueba',
        'active' => 'Al día',
        'grace' => 'Pago vencido (en gracia)',
        'read_only' => 'Pago vencido: solo lectura',
        'expired' => 'Vencido: bajó al plan gratis',
        'suspended' => 'Suspendida',
    ];

    /** @var array<string, bool>|null */
    private ?array $overridesCache = null;

    private ?Plan $effectivePlanCache = null;

    protected $fillable = [
        'name', 'slug', 'contact_email', 'contact_phone', 'plan_id', 'status', 'billing_cycle',
        'trial_ends_at', 'current_period_ends_at', 'grace_days', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'grace_days' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Tenant $tenant): void {
            $tenant->slug ??= static::uniqueSlug($tenant->name);
        });
    }

    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'cuenta';
        $slug = $base;
        $suffix = 2;

        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('cover-photo')
            ->useDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('optimized')
            ->format('webp')
            ->quality(85)
            ->width(1400)
            ->performOnCollections('cover-photo')
            ->nonQueued();
    }

    /** Foto de portada que la cuenta subió para su panel, o null si usa la de la plataforma. */
    public function coverPhotoUrl(): ?string
    {
        return $this->getFirstMedia('cover-photo')?->getAvailableUrl(['optimized']);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Fincas de la cuenta. La relación ya filtra por cuenta, así que no aplica el filtro de fincas del usuario conectado. */
    public function farms(): HasMany
    {
        return $this->hasMany(Farm::class)->withoutGlobalScope(FarmAccessScope::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    /**
     * Estado de la suscripción: free, trial, active, grace, read_only, expired o suspended.
     */
    public function subscriptionState(): string
    {
        if ($this->status === 'suspended') {
            return 'suspended';
        }

        if (! $this->plan || $this->plan->is_free) {
            return 'free';
        }

        if ($this->status === 'trial') {
            return $this->trial_ends_at?->isFuture() ? 'trial' : 'expired';
        }

        if ($this->current_period_ends_at === null || $this->current_period_ends_at->isFuture()) {
            return 'active';
        }

        $graceEndsAt = $this->current_period_ends_at->copy()->addDays($this->grace_days);

        if ($graceEndsAt->isFuture()) {
            return 'grace';
        }

        return $graceEndsAt->addDays(self::READ_ONLY_DAYS)->isFuture() ? 'read_only' : 'expired';
    }

    /** Si la cuenta solo puede consultar su información porque no pagó a tiempo. */
    public function isReadOnly(): bool
    {
        return $this->subscriptionState() === 'read_only';
    }

    /**
     * Valor de los días ya pagados que la cuenta no alcanzará a usar si cambia a otro plan hoy. Al aprobar el pago
     * del plan nuevo, su periodo empieza ese día, así que ese saldo se descuenta para no cobrar dos veces.
     * Se calcula con lo que el cliente pagó de verdad en su último pago aprobado (con cupón incluido) o, si no hay
     * pagos, con el precio de lista del plan.
     */
    public function unusedCreditFor(Plan $newPlan): float
    {
        if (
            $this->plan_id === $newPlan->getKey()
            || $this->subscriptionState() !== 'active'
            || ! $this->plan
            || $this->plan->is_free
            || ! $this->current_period_ends_at?->isFuture()
        ) {
            return 0.0;
        }

        $lastPayment = $this->payments()
            ->where('status', 'approved')
            ->where('plan_id', $this->plan_id)
            ->latest('period_ends_at')
            ->first();
        $pricePerMonth = $lastPayment
            ? (float) $lastPayment->amount / max(1, $lastPayment->months)
            : $this->plan->priceFor($this->billing_cycle ?? 'monthly') / (Plan::CYCLE_MONTHS[$this->billing_cycle ?? 'monthly'] ?? 1);
        $remainingDays = now()->diffInSeconds($this->current_period_ends_at) / 86400;

        return round($pricePerMonth * $remainingDays / 30, 0);
    }

    /** Último día de solo lectura antes de bajar al plan gratuito, o null si el plan no vence. */
    public function readOnlyEndsAt(): ?Carbon
    {
        return $this->current_period_ends_at?->copy()->addDays($this->grace_days + self::READ_ONLY_DAYS);
    }

    /** Plan que realmente aplica hoy: el contratado mientras esté al día, en gracia o en solo lectura; si no, el gratuito. */
    public function effectivePlan(): ?Plan
    {
        if ($this->effectivePlanCache) {
            return $this->effectivePlanCache;
        }

        return $this->effectivePlanCache = in_array($this->subscriptionState(), ['expired', 'suspended'], true)
            ? Plan::fallbackFree()
            : $this->plan;
    }

    public function hasModule(string $module): bool
    {
        $overrides = $this->moduleOverrides();

        if (array_key_exists($module, $overrides)) {
            return $overrides[$module];
        }

        return (bool) $this->effectivePlan()?->includesModule($module);
    }

    /**
     * Módulos activados (true) o quitados (false) a mano para esta cuenta, por encima del plan.
     *
     * @return array<string, bool>
     */
    public function moduleOverrides(): array
    {
        return $this->overridesCache ??= DB::table('tenant_module_overrides')
            ->where('tenant_id', $this->getKey())
            ->pluck('enabled', 'module')
            ->map(fn ($enabled): bool => (bool) $enabled)
            ->all();
    }

    /**
     * @param  array<string, bool|null>  $overrides  módulo => true (forzar), false (quitar) o null (según el plan)
     */
    public function syncModuleOverrides(array $overrides): void
    {
        DB::transaction(function () use ($overrides): void {
            DB::table('tenant_module_overrides')->where('tenant_id', $this->getKey())->delete();

            $rows = collect($overrides)
                ->filter(fn (?bool $enabled): bool => $enabled !== null)
                ->map(fn (bool $enabled, string $module): array => ['tenant_id' => $this->getKey(), 'module' => $module, 'enabled' => $enabled])
                ->values()
                ->all();

            DB::table('tenant_module_overrides')->insert($rows);
        });

        $this->overridesCache = null;
    }

    /**
     * Uso actual frente a los límites del plan vigente (null = sin límite).
     *
     * @return array<string, array{label: string, used: int, limit: int|null}>
     */
    public function usage(): array
    {
        $plan = $this->effectivePlan();

        return [
            'farms' => ['label' => 'Fincas', 'used' => $this->farms()->count(), 'limit' => $plan?->max_farms],
            'animals' => ['label' => 'Animales activos', 'used' => $this->activeAnimalsCount(), 'limit' => $plan?->max_animals],
            'users' => ['label' => 'Usuarios', 'used' => $this->users()->count(), 'limit' => $plan?->max_users],
        ];
    }

    public function activeAnimalsCount(): int
    {
        return Animal::query()
            ->withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereIn('farm_id', Farm::query()->withoutGlobalScopes()->where('tenant_id', $this->getKey())->select('id'))
            ->count();
    }

    /** Si ya alcanzó el límite de fincas, animales o usuarios del plan vigente. */
    public function reachedLimit(string $resource): bool
    {
        $usage = $this->usage()[$resource] ?? null;

        return $usage !== null && $usage['limit'] !== null && $usage['used'] >= $usage['limit'];
    }

    /** Días que faltan para el vencimiento del periodo pagado o de la prueba (negativo si ya pasó). */
    public function daysUntilRenewal(): ?int
    {
        $date = $this->subscriptionState() === 'trial' ? $this->trial_ends_at : $this->current_period_ends_at;

        return $date ? (int) ceil(now()->diffInDays($date, false)) : null;
    }

    /**
     * Extiende el periodo pagado: si aún está vigente, se suma desde el vencimiento; si no, desde hoy.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function extendSubscription(Plan $plan, string $cycle, int $months): array
    {
        $startsAt = $this->plan_id === $plan->getKey() && $this->status === 'active' && $this->current_period_ends_at?->isFuture()
            ? $this->current_period_ends_at->copy()
            : now();
        $endsAt = $startsAt->copy()->addMonthsNoOverflow($months);

        $this->forceFill([
            'plan_id' => $plan->getKey(),
            'billing_cycle' => $cycle,
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_ends_at' => $endsAt,
        ])->save();

        $this->effectivePlanCache = null;

        return [$startsAt, $endsAt];
    }
}
