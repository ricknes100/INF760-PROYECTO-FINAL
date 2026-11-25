<?php

namespace App\Exports;

use App\Support\ExcelSafe;
use Generator;
use Illuminate\Support\Carbon;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Exportación genérica de un informe: encabezados en español en la primera fila, filas por
 * chunks (generador, sin cargar todo en memoria), montos como número, fechas como fecha y una
 * fila de totales al final. Todo texto pasa por ExcelSafe (sin inyección de fórmulas).
 *
 * Columnas: [['key' => 'amount', 'heading' => 'Monto (Bs)', 'type' => 'money|date|int|text', 'width' => 14], ...]
 */
class ReportExport implements FromGenerator, WithHeadings, WithColumnFormatting, WithColumnWidths, WithStyles, WithTitle
{
    public const MONEY_FORMAT = '#,##0.00';
    public const DATE_FORMAT = NumberFormat::FORMAT_DATE_DDMMYYYY;

    /**
     * @param  array<int, array{key: string, heading: string, type: string, width: int}>  $columns
     * @param  iterable<array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $totals  filas de totales (clave de columna => valor), al final
     */
    public function __construct(
        private string $title,
        private array $columns,
        private iterable $rows,
        private array $totals,
    ) {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function headings(): array
    {
        return array_column($this->columns, 'heading');
    }

    public function generator(): Generator
    {
        foreach ($this->rows as $row) {
            yield $this->cells($row);
        }

        foreach ($this->totals as $total) {
            yield $this->cells($total);
        }
    }

    public function columnFormats(): array
    {
        $formats = [];
        foreach ($this->columns as $i => $column) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $format = match ($column['type']) {
                'money' => self::MONEY_FORMAT,
                'date' => self::DATE_FORMAT,
                'int' => NumberFormat::FORMAT_NUMBER,
                default => null,
            };
            if ($format) {
                $formats[$letter] = $format;
            }
        }

        return $formats;
    }

    public function columnWidths(): array
    {
        $widths = [];
        foreach ($this->columns as $i => $column) {
            $widths[\PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1)] = $column['width'];
        }

        return $widths;
    }

    public function styles(Worksheet $sheet): array
    {
        $last = $sheet->getHighestRow();
        $styles = [1 => ['font' => ['bold' => true]]];   // encabezados

        for ($row = $last - count($this->totals) + 1; $row <= $last; $row++) {
            $styles[$row] = ['font' => ['bold' => true]];   // filas de totales
        }

        return $styles;
    }

    /** @return array<int, float|int|string|null> */
    private function cells(array $row): array
    {
        return array_map(function (array $column) use ($row) {
            $value = $row[$column['key']] ?? null;

            return match ($column['type']) {
                'money' => $value === null ? null : round((float) $value, 2),
                'int' => $value === null ? null : (int) $value,
                'date' => $value ? Date::PHPToExcel(Carbon::parse($value)->startOfDay()) : null,
                default => $value === null ? null : ExcelSafe::text((string) $value),
            };
        }, $this->columns);
    }
}
