<?php

namespace App\Services\Voice;

/**
 * Convierte números dichos en palabras a cifras dentro de un texto ya normalizado (minúsculas, sin tildes):
 * «pesa cuatrocientos doce kilos» → «pesa 412 kilos», «doce y medio litros» → «12.5 litros»,
 * «tres coma cinco» → «3.5». También une decimales con coma («12,5» → «12.5»).
 */
class SpokenNumbers
{
    private const UNITS = [
        'cero' => 0, 'un' => 1, 'uno' => 1, 'una' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5,
        'seis' => 6, 'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12,
        'trece' => 13, 'catorce' => 14, 'quince' => 15, 'dieciseis' => 16, 'diecisiete' => 17,
        'dieciocho' => 18, 'diecinueve' => 19, 'veinte' => 20, 'veintiun' => 21, 'veintiuno' => 21,
        'veintiuna' => 21, 'veintidos' => 22, 'veintitres' => 23, 'veinticuatro' => 24, 'veinticinco' => 25,
        'veintiseis' => 26, 'veintisiete' => 27, 'veintiocho' => 28, 'veintinueve' => 29,
    ];

    private const TENS = [
        'treinta' => 30, 'cuarenta' => 40, 'cincuenta' => 50, 'sesenta' => 60,
        'setenta' => 70, 'ochenta' => 80, 'noventa' => 90,
    ];

    private const HUNDREDS = [
        'cien' => 100, 'ciento' => 100, 'doscientos' => 200, 'doscientas' => 200, 'trescientos' => 300,
        'trescientas' => 300, 'cuatrocientos' => 400, 'cuatrocientas' => 400, 'quinientos' => 500,
        'quinientas' => 500, 'seiscientos' => 600, 'seiscientas' => 600, 'setecientos' => 700,
        'setecientas' => 700, 'ochocientos' => 800, 'ochocientas' => 800, 'novecientos' => 900, 'novecientas' => 900,
    ];

    public static function toDigits(string $text): string
    {
        $text = preg_replace('/(\d)\.(\d{3})(?!\d)/', '$1$2', $text);
        $text = preg_replace('/(\d),(\d)/', '$1.$2', $text);
        $tokens = preg_split('/\s+/', trim($text)) ?: [];
        $output = [];
        $count = count($tokens);

        for ($index = 0; $index < $count; $index++) {
            [$value, $consumed] = self::readNumber($tokens, $index);

            if ($consumed === 0) {
                $output[] = $tokens[$index];

                continue;
            }

            $index += $consumed;

            if (in_array($tokens[$index] ?? null, ['coma', 'punto'], true) && preg_match('/^\d+$/', $tokens[$index + 1] ?? '') !== 1) {
                [$decimals, $decimalTokens] = self::readNumber($tokens, $index + 1);

                if ($decimalTokens > 0) {
                    $value = (float) ($value.'.'.$decimals);
                    $index += $decimalTokens + 1;
                }
            } elseif (in_array($tokens[$index] ?? null, ['coma', 'punto'], true) && preg_match('/^\d+$/', $tokens[$index + 1] ?? '') === 1) {
                $value = (float) ($value.'.'.$tokens[$index + 1]);
                $index += 2;
            }

            if (($tokens[$index] ?? null) === 'y' && in_array($tokens[$index + 1] ?? null, ['medio', 'media'], true)) {
                $value += 0.5;
                $index += 2;
            }

            $output[] = self::format($value);
            $index--;
        }

        return implode(' ', $output);
    }

    /**
     * Lee un número a partir de la posición dada.
     *
     * @param  list<string>  $tokens
     * @return array{0: int|float, 1: int} valor y cantidad de palabras usadas (0 si no hay número)
     */
    private static function readNumber(array $tokens, int $start): array
    {
        if (preg_match('/^\d+(\.\d+)?$/', $tokens[$start] ?? '') === 1) {
            $value = (float) $tokens[$start] == (int) $tokens[$start] ? (int) $tokens[$start] : (float) $tokens[$start];

            return ($tokens[$start + 1] ?? null) === 'mil' ? [$value * 1000, 2] : [$value, 1];
        }

        $total = 0;
        $current = 0;
        $index = $start;
        $sawNumber = false;
        $lastKind = null;

        while ($index < count($tokens)) {
            $token = $tokens[$index];

            if (isset(self::HUNDREDS[$token]) && in_array($lastKind, [null, 'thousand'], true)) {
                $current += self::HUNDREDS[$token];
                $lastKind = 'hundred';
            } elseif (isset(self::TENS[$token]) && in_array($lastKind, [null, 'hundred', 'thousand'], true)) {
                $current += self::TENS[$token];
                $lastKind = 'ten';
            } elseif (isset(self::UNITS[$token]) && in_array($lastKind, [null, 'hundred', 'thousand', 'ten_and'], true)) {
                $current += self::UNITS[$token];
                $lastKind = 'unit';
            } elseif ($token === 'y' && $lastKind === 'ten' && isset(self::UNITS[$tokens[$index + 1] ?? '']) && (self::UNITS[$tokens[$index + 1]] ?? 10) < 10) {
                $lastKind = 'ten_and';
            } elseif ($token === 'mil' && $lastKind !== 'thousand') {
                $total += max(1, $current) * 1000;
                $current = 0;
                $lastKind = 'thousand';
            } else {
                break;
            }

            $sawNumber = true;
            $index++;
        }

        if (! $sawNumber || $lastKind === 'ten_and') {
            return [0, 0];
        }

        return [$total + $current, $index - $start];
    }

    private static function format(int|float $value): string
    {
        return floor($value) == $value ? (string) (int) $value : rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
