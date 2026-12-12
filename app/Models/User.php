<?php

namespace App\Models;

use App\AccessControl;
use App\Notifications\VerifyAccountEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'account_status', 'auth_method'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'terms_accepted_ip'])]
class User extends Authenticatable implements HasMedia, MustVerifyEmail
{
    protected $attributes = [
        'account_status' => 'active',
        'auth_method' => 'password',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, InteractsWithMedia, LogsActivity, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'first_login_at' => 'datetime',
            'invited_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            $user->tenant_id ??= auth()->user()?->tenant_id;
        });
    }

    /** Envía el correo de Rincón Ganadero para confirmar el correo de la cuenta. */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify((new VerifyAccountEmail)->locale('es'));
    }

    public function isActive(): bool
    {
        return $this->account_status === 'active';
    }

    /** Cuenta (cliente) a la que pertenece. Nulo solo para usuarios anteriores a la venta por suscripción. */
    /**
     * Días que dura vigente el enlace de una invitación por correo.
     */
    public const INVITATION_DAYS = 7;

    public function hasPendingInvitation(): bool
    {
        return $this->account_status === 'pending' && $this->invited_at !== null;
    }

    /**
     * Enlace firmado de la invitación. Lleva la fecha del envío: al reenviarla, los enlaces anteriores dejan de servir.
     */
    public function invitationUrl(): string
    {
        return URL::temporarySignedRoute(
            'invitations.show',
            $this->invited_at->copy()->addDays(self::INVITATION_DAYS),
            ['user' => $this->getKey(), 'sent' => $this->invited_at->getTimestamp()],
        );
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Deja constancia de que aceptó los términos de uso y la política de privacidad vigentes (prueba de la
     * autorización que exige la Ley 1581 de 2012). No guarda: quien la llama decide cuándo guardar.
     */
    public function recordTermsAcceptance(?string $ipAddress): static
    {
        return $this->forceFill([
            'terms_accepted_at' => now(),
            'terms_version' => config('legal.version'),
            'terms_accepted_ip' => $ipAddress,
        ]);
    }

    /** Dueño de la plataforma: administra clientes, planes, cupones y pagos. */
    public function isPlatformOwner(): bool
    {
        return $this->hasRole(AccessControl::SUPER_ADMIN_ROLE);
    }

    /** Si el plan de su cuenta incluye el módulo. Sin cuenta, o siendo el dueño de la plataforma, tiene todos. */
    public function hasModule(string $module): bool
    {
        return $this->tenant_id === null || $this->isPlatformOwner() || (bool) $this->tenant?->hasModule($module);
    }

    /** Superadministrador sin cuenta asignada: ve los datos de todas las fincas, como antes de la venta por suscripción. */
    public function seesEveryFarm(): bool
    {
        return $this->tenant_id === null && $this->isPlatformOwner();
    }

    public function farms(): BelongsToMany
    {
        return $this->belongsToMany(Farm::class)->withTimestamps();
    }

    public function notificationPreference(): HasOne
    {
        return $this->hasOne(NotificationPreference::class);
    }

    public function pushSubscriptions(): HasMany
    {
        return $this->hasMany(PushSubscription::class);
    }

    public function accessibleFarmIdsQuery(): QueryBuilder
    {
        if ($this->hasRole(AccessControl::SUPER_ADMIN_ROLE)) {
            return DB::table('farms')
                ->whereNull('deleted_at')
                ->when($this->tenant_id, fn (QueryBuilder $query, int $tenantId) => $query->where('tenant_id', $tenantId))
                ->select('id');
        }

        return DB::table('farm_user')
            ->join('farms', 'farm_user.farm_id', '=', 'farms.id')
            ->whereNull('farms.deleted_at')
            ->where('farm_user.user_id', $this->getKey())
            ->when($this->tenant_id, fn (QueryBuilder $query, int $tenantId) => $query->where('farms.tenant_id', $tenantId))
            ->select('farm_user.farm_id');
    }

    /**
     * Ids de las fincas que la persona puede ver.
     *
     * @return list<int>
     */
    public function accessibleFarmIds(): array
    {
        return Farm::query()->withoutGlobalScopes()->whereIn('id', $this->accessibleFarmIdsQuery())->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
    }

    public function canAccessFarm(?int $farmId): bool
    {
        if ($farmId === null) {
            return false;
        }

        if ($this->seesEveryFarm()) {
            return true;
        }

        if ($this->hasRole(AccessControl::SUPER_ADMIN_ROLE)) {
            return DB::table('farms')->where('id', $farmId)->where('tenant_id', $this->tenant_id)->exists();
        }

        return $this->farms()
            ->whereKey($farmId)
            ->when($this->tenant_id, fn ($query, int $tenantId) => $query->where('farms.tenant_id', $tenantId))
            ->exists();
    }

    public function canAccessUser(User $user): bool
    {
        if ($this->is($user)) {
            return true;
        }

        if ($this->hasRole(AccessControl::SUPER_ADMIN_ROLE)) {
            return ! $user->hasRole(AccessControl::SUPER_ADMIN_ROLE)
                && ($this->tenant_id === null || $user->tenant_id === $this->tenant_id);
        }

        return ! $user->hasRole(AccessControl::SUPER_ADMIN_ROLE)
            && $user->farms()
                ->whereIn('farms.id', $this->accessibleFarmIdsQuery())
                ->exists();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'account_status', 'auth_method'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('users');
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('profile-photo')
            ->useDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('optimized')
            ->format('webp')
            ->quality(88)
            ->width(512)
            ->height(512)
            ->performOnCollections('profile-photo')
            ->nonQueued();
    }
}
