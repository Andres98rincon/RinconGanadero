<?php

namespace App\Models;

use App\Models\Concerns\ScopesToAccessibleFarms;
use Database\Factories\AnimalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class Animal extends Model implements HasMedia
{
    /** @use HasFactory<AnimalFactory> */
    use HasFactory, InteractsWithMedia, LogsActivity, ScopesToAccessibleFarms, SoftDeletes;

    protected static function booted(): void
    {
        static::creating(function (self $animal): void {
            if (blank($animal->qr_code)) {
                do {
                    $code = Str::upper(Str::random(16));
                } while (static::query()->where('qr_code', $code)->exists());

                $animal->qr_code = $code;
            }
        });

        static::saved(function (self $animal): void {
            if ($animal->wasRecentlyCreated || $animal->wasChanged(['paddock_id', 'status'])) {
                self::syncPaddockOccupancy([$animal->getOriginal('paddock_id'), $animal->paddock_id]);
            }
        });

        static::deleted(fn (self $animal) => self::syncPaddockOccupancy([$animal->paddock_id]));
        static::restored(fn (self $animal) => self::syncPaddockOccupancy([$animal->paddock_id]));
    }

    /**
     * Actualiza la rotación de los potreros que ganaron o perdieron animales.
     *
     * @param  array<int, int|string|null>  $paddockIds
     */
    private static function syncPaddockOccupancy(array $paddockIds): void
    {
        Paddock::query()
            ->withoutGlobalScopes()
            ->whereKey(array_unique(array_filter($paddockIds)))
            ->get()
            ->each(fn (Paddock $paddock) => $paddock->syncOccupancy());
    }

    public const SPECIES = [
        'bovine' => 'Bovino',
        'goat' => 'Caprino',
        'sheep' => 'Ovino',
        'pig' => 'Porcino',
        'horse' => 'Equino',
        'buffalo' => 'Bufalino',
        'other' => 'Otro',
    ];

    public const MAX_GALLERY_PHOTOS = 4;

    public const STATUSES = [
        'active' => 'En la finca',
        'sold' => 'Vendido',
        'deceased' => 'Fallecido',
        'transferred' => 'Trasladado',
        'missing' => 'Extraviado',
    ];

    protected $fillable = [
        'ear_tag',
        'name',
        'species',
        'breed_id',
        'farm_id',
        'paddock_id',
        'sex',
        'identification_method',
        'microchip',
        'registration_number',
        'birth_date',
        'birth_weight_kg',
        'color',
        'markings',
        'purpose',
        'status',
        'reproductive_status',
        'location',
        'dam_id',
        'sire_id',
        'acquisition_type',
        'acquisition_date',
        'acquisition_cost',
        'supplier_name',
        'current_weight_kg',
        'last_weighed_at',
        'health_notes',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'acquisition_date' => 'date',
            'last_weighed_at' => 'date',
            'expected_calving_date' => 'date',
            'birth_weight_kg' => 'decimal:2',
            'current_weight_kg' => 'decimal:2',
            'acquisition_cost' => 'decimal:2',
        ];
    }

    public function getFormattedAgeAttribute(): ?string
    {
        if (! $this->birth_date) {
            return null;
        }

        $age = $this->birth_date->diff(today());
        $parts = [];

        foreach ([[$age->y, 'año', 'años'], [$age->m, 'mes', 'meses'], [$age->d, 'día', 'días']] as [$value, $singular, $plural]) {
            if ($value > 0) {
                $parts[] = $value.' '.($value === 1 ? $singular : $plural);
            }
        }

        return $parts === [] ? '0 días' : implode(', ', $parts);
    }

    /**
     * Edad corta para tarjetas: «2 años y 3 meses», «2 meses y 3 días» o «24 días».
     */
    public function getShortAgeAttribute(): ?string
    {
        return $this->birth_date ? self::shortAge($this->birth_date, today()) : null;
    }

    public static function shortAge(\DateTimeInterface $birthDate, \DateTimeInterface $today): string
    {
        $age = $birthDate->diff($today);
        $unit = fn (int $value, string $singular, string $plural): string => $value.' '.($value === 1 ? $singular : $plural);

        return match (true) {
            $age->invert === 1 => '0 días',
            $age->y > 0 => $unit($age->y, 'año', 'años').($age->m > 0 ? ' y '.$unit($age->m, 'mes', 'meses') : ''),
            $age->m > 0 => $unit($age->m, 'mes', 'meses').($age->d > 0 ? ' y '.$unit($age->d, 'día', 'días') : ''),
            default => $unit($age->d, 'día', 'días'),
        };
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('animals');
    }

    public function breed(): BelongsTo
    {
        return $this->belongsTo(Breed::class);
    }

    public function farm(): BelongsTo
    {
        return $this->belongsTo(Farm::class);
    }

    public function paddock(): BelongsTo
    {
        return $this->belongsTo(Paddock::class);
    }

    public function dam(): BelongsTo
    {
        return $this->belongsTo(self::class, 'dam_id');
    }

    public function sire(): BelongsTo
    {
        return $this->belongsTo(self::class, 'sire_id');
    }

    public function offspringAsDam(): HasMany
    {
        return $this->hasMany(self::class, 'dam_id');
    }

    public function offspringAsSire(): HasMany
    {
        return $this->hasMany(self::class, 'sire_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(AnimalEvent::class);
    }

    public function weightEvents(): HasMany
    {
        return $this->events()->whereNotNull('weight_kg');
    }

    public function valuations(): HasMany
    {
        return $this->hasMany(AnimalValuation::class);
    }

    public function financialTransactions(): HasMany
    {
        return $this->hasMany(FinancialTransaction::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(AnimalMovement::class);
    }

    public function syncCurrentWeightFromEvents(bool $preserveLaterSnapshot = false): void
    {
        $latestWeightEvent = $this->weightEvents()
            ->latest('event_date')
            ->latest('id')
            ->first();

        if (
            $preserveLaterSnapshot
            && $latestWeightEvent
            && $this->last_weighed_at
            && $latestWeightEvent->event_date->lessThan($this->last_weighed_at)
        ) {
            return;
        }

        $this->disableLogging();

        try {
            $this->forceFill([
                'current_weight_kg' => $latestWeightEvent?->weight_kg,
                'last_weighed_at' => $latestWeightEvent?->event_date,
            ])->save();
        } finally {
            $this->enableLogging();
        }
    }

    public function reproductiveEvents(): HasMany
    {
        return $this->hasMany(ReproductiveEvent::class);
    }

    public function latestReproductiveEvent(): HasOne
    {
        return $this->hasOne(ReproductiveEvent::class)->latestOfMany(['event_date', 'id']);
    }

    public function calvingEvents(): BelongsToMany
    {
        return $this->belongsToMany(ReproductiveEvent::class, 'reproductive_event_calves')
            ->withTimestamps();
    }

    public function milkProductionRecords(): HasMany
    {
        return $this->hasMany(MilkProductionRecord::class);
    }

    public function productionRecords(): HasMany
    {
        return $this->milkProductionRecords();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photo')
            ->useDisk('public')
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);

        $this->addMediaCollection('gallery')
            ->useDisk('public')
            ->onlyKeepLatest(self::MAX_GALLERY_PHOTOS)
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * Versiones WebP comprimidas: «thumb» para tarjetas y miniaturas, «optimized» para la ficha y el visor.
     */
    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->format('webp')
            ->quality(76)
            ->width(560)
            ->height(560)
            ->sharpen(6)
            ->performOnCollections('photo', 'gallery')
            ->nonQueued();

        $this->addMediaConversion('optimized')
            ->format('webp')
            ->quality(80)
            ->width(1600)
            ->height(1600)
            ->sharpen(4)
            ->performOnCollections('photo', 'gallery')
            ->nonQueued();
    }

    /**
     * Fotos de desarrollo ordenadas cronológicamente por la fecha en que se tomaron.
     *
     * @return Collection<int, Media>
     */
    public function developmentPhotos(): Collection
    {
        return $this->getMedia('gallery')
            ->sortBy(fn (Media $media): string => (string) ($media->getCustomProperty('taken_on') ?? $media->created_at?->toDateString()))
            ->values();
    }

    public function syncReproductiveStatus(): void
    {
        $latestEvent = $this->reproductiveEvents()
            ->whereIn('event_type', array_keys(ReproductiveEvent::TYPES))
            ->latest('event_date')
            ->latest('id')
            ->first();

        if (! $latestEvent) {
            return;
        }

        [$status, $expectedCalvingDate] = match ($latestEvent->event_type) {
            'heat', 'abortion' => ['open', null],
            'natural_mating', 'artificial_insemination' => ['served', null],
            'pregnancy_diagnosis' => $latestEvent->diagnosis_result === 'pregnant'
                ? ['pregnant', $latestEvent->expected_calving_date]
                : ['open', null],
            'calving' => ['lactating', null],
        };

        $this->forceFill([
            'reproductive_status' => $status,
            'expected_calving_date' => $expectedCalvingDate,
        ])->save();
    }
}
