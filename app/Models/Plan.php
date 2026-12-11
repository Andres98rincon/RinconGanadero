<?php

namespace App\Models;

use App\Services\Billing\ModuleCatalog;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Plan de suscripción: precio, límites de uso y módulos incluidos.
 *
 * @property bool $is_free
 * @property bool $is_default
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory;

    public const CYCLE_MONTHS = ['monthly' => 1, 'yearly' => 12];

    public const CYCLE_LABELS = ['monthly' => 'Mensual', 'yearly' => 'Anual'];

    /** @var list<string>|null */
    private ?array $moduleKeysCache = null;

    protected $fillable = [
        'name', 'slug', 'description', 'price_monthly', 'price_yearly', 'is_free', 'is_active', 'is_default',
        'trial_days', 'max_farms', 'max_animals', 'max_users', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'price_monthly' => 'decimal:2',
            'price_yearly' => 'decimal:2',
            'is_free' => 'boolean',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'trial_days' => 'integer',
            'max_farms' => 'integer',
            'max_animals' => 'integer',
            'max_users' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** Plan gratuito al que bajan las cuentas que no renuevan. */
    public static function fallbackFree(): ?self
    {
        return static::query()->where('is_free', true)->where('is_active', true)->orderByDesc('is_default')->orderBy('sort_order')->first();
    }

    /** Plan con el que empiezan las cuentas que se registran solas. */
    public static function forRegistration(): ?self
    {
        return static::query()->where('is_active', true)->where('is_default', true)->first() ?? static::fallbackFree();
    }

    /**
     * @return list<string>
     */
    public function moduleKeys(): array
    {
        return $this->moduleKeysCache ??= DB::table('plan_modules')
            ->where('plan_id', $this->getKey())
            ->whereIn('module', ModuleCatalog::keys())
            ->pluck('module')
            ->all();
    }

    /**
     * @param  list<string>  $modules
     */
    public function syncModules(array $modules): void
    {
        $modules = array_values(array_intersect(ModuleCatalog::keys(), $modules));

        DB::transaction(function () use ($modules): void {
            DB::table('plan_modules')->where('plan_id', $this->getKey())->delete();
            DB::table('plan_modules')->insert(array_map(fn (string $module): array => ['plan_id' => $this->getKey(), 'module' => $module], $modules));
        });

        $this->moduleKeysCache = $modules;
    }

    public function includesModule(string $module): bool
    {
        return in_array($module, $this->moduleKeys(), true);
    }

    public function priceFor(string $cycle): float
    {
        return (float) ($cycle === 'yearly' ? $this->price_yearly : $this->price_monthly);
    }

    /** Ahorro del plan anual frente a pagar 12 meses, en porcentaje entero. */
    public function yearlySavingsPercent(): int
    {
        $twelveMonths = (float) $this->price_monthly * 12;

        return $twelveMonths > 0 && (float) $this->price_yearly > 0
            ? max(0, (int) round(100 - ((float) $this->price_yearly / $twelveMonths * 100)))
            : 0;
    }
}
