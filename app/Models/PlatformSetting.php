<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Ajustes del negocio que el dueño de la plataforma edita sin tocar el código: datos del emisor de las facturas
 * de suscripción e instrucciones de pago que ven los clientes.
 */
class PlatformSetting extends Model
{
    private const CACHE_KEY = 'platform-settings';

    /** @var array<string, array{label: string, type: string, hint?: string}> */
    public const FIELDS = [
        'issuer_name' => ['label' => 'Nombre o razón social', 'type' => 'text'],
        'issuer_tax_id' => ['label' => 'NIT o cédula', 'type' => 'text'],
        'issuer_email' => ['label' => 'Correo de contacto', 'type' => 'email'],
        'issuer_phone' => ['label' => 'Teléfono / WhatsApp', 'type' => 'text'],
        'issuer_address' => ['label' => 'Dirección y ciudad', 'type' => 'text'],
        'payment_instructions' => ['label' => 'Cómo pagar', 'type' => 'textarea', 'hint' => 'Lo ven tus clientes en "Mi plan". Ej.: Nequi 300 000 0000 a nombre de…; Bancolombia ahorros 000-000000-00.'],
        'invoice_footer' => ['label' => 'Nota al pie de las facturas', 'type' => 'textarea', 'hint' => 'Ej.: régimen tributario o agradecimiento.'],
    ];

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /**
     * @return array<string, string|null>
     */
    public static function values(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => array_merge(
            array_fill_keys(array_keys(self::FIELDS), null),
            static::query()->pluck('value', 'key')->all(),
        ));
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return static::values()[$key] ?? $default;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public static function store(array $values): void
    {
        foreach (array_intersect_key($values, self::FIELDS) as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        Cache::forget(self::CACHE_KEY);
    }
}
