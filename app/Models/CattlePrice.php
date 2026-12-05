<?php

namespace App\Models;

use Database\Factories\CattlePriceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Precio de referencia del ganado en pie por zona, categoría y día.
 */
class CattlePrice extends Model
{
    /** @use HasFactory<CattlePriceFactory> */
    use HasFactory;

    public const ZONES = [
        'cundinamarca' => 'Cundinamarca',
        'meta' => 'Meta (Llanos)',
        'casanare' => 'Casanare',
        'boyaca' => 'Boyacá',
        'tolima' => 'Tolima',
        'antioquia' => 'Antioquia',
        'cordoba' => 'Córdoba',
        'santander' => 'Santander',
    ];

    /**
     * Categorías del mercado de ganado en pie. «unit» indica cómo se negocia normalmente:
     * por kilo en pie o por cabeza (vaca parida, toro reproductor).
     *
     * @var array<string, array{label: string, age: string, unit: string, icon: string, tone: string}>
     */
    public const CATEGORIES = [
        'ternero' => ['label' => 'Ternero de destete', 'age' => 'Macho de 7 a 10 meses', 'unit' => 'kg', 'icon' => 'calf', 'tone' => 'sky'],
        'ternera' => ['label' => 'Ternera de destete', 'age' => 'Hembra de 7 a 10 meses', 'unit' => 'kg', 'icon' => 'calf', 'tone' => 'pink'],
        'novillo_levante' => ['label' => 'Novillo de levante', 'age' => 'Macho de 12 a 24 meses', 'unit' => 'kg', 'icon' => 'steer', 'tone' => 'green'],
        'novillo_gordo' => ['label' => 'Novillo gordo', 'age' => 'Listo para sacrificio', 'unit' => 'kg', 'icon' => 'fat', 'tone' => 'orange'],
        'novilla_vientre' => ['label' => 'Novilla de vientre', 'age' => 'Hembra de 18 a 30 meses', 'unit' => 'kg', 'icon' => 'heifer', 'tone' => 'violet'],
        'vaca_gorda' => ['label' => 'Vaca gorda', 'age' => 'Adulta para sacrificio', 'unit' => 'kg', 'icon' => 'cow', 'tone' => 'amber'],
        'vaca_parida' => ['label' => 'Vaca parida', 'age' => 'Con cría al pie', 'unit' => 'head', 'icon' => 'cow_calf', 'tone' => 'teal'],
        'vaca_descarte' => ['label' => 'Vaca de descarte', 'age' => 'Vieja o improductiva', 'unit' => 'kg', 'icon' => 'cull', 'tone' => 'stone'],
        'toro' => ['label' => 'Toro', 'age' => 'Reproductor o de ceba', 'unit' => 'head', 'icon' => 'bull', 'tone' => 'red'],
    ];

    protected $fillable = [
        'zone',
        'category',
        'recorded_on',
        'price_per_kg',
        'price_per_head',
        'source',
        'notes',
        'user_id',
    ];

    protected function casts(): array
    {
        return [
            'recorded_on' => 'date',
            'price_per_kg' => 'decimal:2',
            'price_per_head' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Precio principal según cómo se negocia la categoría (por kilo o por cabeza).
     */
    public function primaryPrice(): ?float
    {
        $unit = self::CATEGORIES[$this->category]['unit'] ?? 'kg';
        $price = $unit === 'head' ? ($this->price_per_head ?? $this->price_per_kg) : ($this->price_per_kg ?? $this->price_per_head);

        return $price !== null ? (float) $price : null;
    }

    public static function zoneLabel(?string $zone): string
    {
        return self::ZONES[$zone] ?? (string) $zone;
    }
}
