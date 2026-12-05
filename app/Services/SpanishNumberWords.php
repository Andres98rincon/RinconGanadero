<?php

namespace App\Services;

/**
 * Escribe cantidades en letras en español, por ejemplo para mostrar valores en pesos colombianos.
 */
class SpanishNumberWords
{
    private const UNITS = ['', 'uno', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez', 'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte', 'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];

    private const TENS = ['', '', '', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];

    private const HUNDREDS = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

    /**
     * «1.250.000» → «un millón doscientos cincuenta mil pesos». Se redondea al peso.
     */
    public static function pesos(float|int|string|null $amount): string
    {
        $value = (int) round(abs((float) $amount));
        $prefix = (float) $amount < 0 ? 'menos ' : '';

        if ($value === 0) {
            return 'cero pesos';
        }

        $words = self::integer($value);
        $isRoundMillions = $value >= 1000000 && $value % 1000000 === 0;
        $words = self::apocopate($words);

        return $prefix.$words.($isRoundMillions ? ' de pesos' : ($value === 1 ? ' peso' : ' pesos'));
    }

    public static function integer(int $number): string
    {
        if ($number === 0) {
            return 'cero';
        }

        $parts = [];
        $scales = [
            [1000000000000, 'billón', 'billones'],
            [1000000, 'millón', 'millones'],
        ];

        foreach ($scales as [$size, $singular, $plural]) {
            if ($number >= $size) {
                $count = intdiv($number, $size);
                $parts[] = $count === 1 ? 'un '.$singular : self::apocopate(self::upToMillion($count)).' '.$plural;
                $number %= $size;
            }
        }

        if ($number > 0) {
            $parts[] = self::upToMillion($number);
        }

        return implode(' ', $parts);
    }

    private static function upToMillion(int $number): string
    {
        $thousands = intdiv($number, 1000);
        $rest = $number % 1000;
        $parts = [];

        if ($thousands === 1) {
            $parts[] = 'mil';
        } elseif ($thousands > 1) {
            $parts[] = self::apocopate(self::belowThousand($thousands)).' mil';
        }

        if ($rest > 0) {
            $parts[] = self::belowThousand($rest);
        }

        return implode(' ', $parts);
    }

    private static function belowThousand(int $number): string
    {
        if ($number === 100) {
            return 'cien';
        }

        $hundreds = intdiv($number, 100);
        $rest = $number % 100;
        $parts = $hundreds > 0 ? [self::HUNDREDS[$hundreds]] : [];

        if ($rest > 0) {
            $parts[] = $rest < 30
                ? self::UNITS[$rest]
                : self::TENS[intdiv($rest, 10)].($rest % 10 > 0 ? ' y '.self::UNITS[$rest % 10] : '');
        }

        return implode(' ', $parts);
    }

    /**
     * «veintiuno mil» → «veintiún mil», «treinta y uno millones» → «treinta y un millones».
     */
    private static function apocopate(string $words): string
    {
        return preg_replace(['/veintiuno$/', '/uno$/'], ['veintiún', 'un'], $words);
    }
}
