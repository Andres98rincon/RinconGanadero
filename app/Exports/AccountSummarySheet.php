<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Primera hoja del archivo "Mis datos": de quién es la información, cuándo se descargó y cuántos registros
 * trae cada hoja.
 */
class AccountSummarySheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  array<int, array<int, string|int>>  $rows
     */
    public function __construct(private readonly array $rows) {}

    /**
     * @return array<int, array<int, string|int>>
     */
    public function array(): array
    {
        return array_map(
            fn (array $row): array => array_map(fn (mixed $value): mixed => AnimalExport::protectSpreadsheetFormula($value), $row),
            $this->rows,
        );
    }

    public function title(): string
    {
        return 'Resumen';
    }

    /**
     * @return array<int, array<string, array<string, bool|int>>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true, 'size' => 14]]];
    }
}
