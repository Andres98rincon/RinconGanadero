<?php

namespace App\Services;

/**
 * Conversión de kilogramos a arrobas colombianas (1 @ = 12,5 kg).
 */
class WeightUnits
{
    public const KILOGRAMS_PER_ARROBA = 12.5;

    public static function toArrobas(float|int|string|null $kilograms): ?float
    {
        if ($kilograms === null || $kilograms === '') {
            return null;
        }

        return round((float) $kilograms / self::KILOGRAMS_PER_ARROBA, 1);
    }

    public static function arrobasLabel(float|int|string|null $kilograms): ?string
    {
        $arrobas = self::toArrobas($kilograms);

        return $arrobas === null ? null : number_format($arrobas, 1, ',', '.').' @';
    }
}
