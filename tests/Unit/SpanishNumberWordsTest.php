<?php

namespace Tests\Unit;

use App\Services\SpanishNumberWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SpanishNumberWordsTest extends TestCase
{
    /**
     * @return array<string, array{float|int, string}>
     */
    public static function amounts(): array
    {
        return [
            'one peso' => [1, 'un peso'],
            'twenty one' => [21, 'veintiún pesos'],
            'one hundred' => [100, 'cien pesos'],
            'thousands with apocope' => [21000, 'veintiún mil pesos'],
            'round million' => [1000000, 'un millón de pesos'],
            'millions with rest' => [35780450, 'treinta y cinco millones setecientos ochenta mil cuatrocientos cincuenta pesos'],
            'thousand millions' => [1000000000, 'mil millones de pesos'],
            'rounds cents' => [1999.6, 'dos mil pesos'],
            'negative' => [-5000, 'menos cinco mil pesos'],
        ];
    }

    #[DataProvider('amounts')]
    public function test_amounts_are_written_in_spanish_pesos(float|int $amount, string $expected): void
    {
        $this->assertSame($expected, SpanishNumberWords::pesos($amount));
    }
}
