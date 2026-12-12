<?php

namespace App\Exports;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Una hoja del archivo "Mis datos": recibe la consulta ya limitada a la cuenta, los encabezados y cómo convertir
 * cada registro en una fila. Protege cada celda de texto contra fórmulas inyectadas.
 */
class AccountDataSheet implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    /**
     * @param  array<int, string>  $headings
     * @param  Closure(mixed): array<int, mixed>  $rowMapper
     */
    public function __construct(
        private readonly string $sheetTitle,
        private readonly Builder $rows,
        private readonly array $headings,
        private readonly Closure $rowMapper,
    ) {}

    public function query(): Builder
    {
        return $this->rows;
    }

    /**
     * @return array<int, mixed>
     */
    public function map(mixed $row): array
    {
        return array_map(
            fn (mixed $value): mixed => AnimalExport::protectSpreadsheetFormula($value),
            ($this->rowMapper)($row),
        );
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return $this->sheetTitle;
    }

    /**
     * @return array<int, array<string, array<string, bool>>>
     */
    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [1 => ['font' => ['bold' => true]]];
    }
}
