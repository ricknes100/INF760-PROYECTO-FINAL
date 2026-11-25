<?php

namespace App\Exports;

use App\Support\PadronImporter;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Plantilla descargable del padrón: hoja "Padrón" (encabezados + fila de ejemplo) e "Instrucciones". */
class PadronTemplateExport implements Export, WithMultipleSheets
{
    /** Fila de ejemplo con tildes y ñ (hay que borrarla antes de importar). */
    public const EXAMPLE = [
        'ci' => '1234567', 'name' => 'Ñandú José', 'first_surname' => 'Peña', 'second_surname' => 'Quispe',
        'phone' => '70123456', 'birth_date' => '1980-05-12', 'affiliation_date' => '2020-03-01', 'status' => 'activo',
        'email' => 'nandu@example.com', 'license_number' => 'L-12345', 'expiration_date' => '2030-01-31',
        'plate' => '1234-ABC', 'brand' => 'Toyota', 'model' => '2015', 'ruat' => '12345678',
    ];

    public function sheets(): array
    {
        $dates = ['birth_date', 'affiliation_date', 'expiration_date'];

        $columns = [];
        foreach (PadronImporter::COLUMNS as $field => $heading) {
            $columns[] = [
                'key' => $field, 'heading' => $heading,
                'type' => in_array($field, $dates, true) ? 'date' : 'text',
                'width' => in_array($field, ['name', 'email'], true) ? 28 : (str_contains($heading, 'Fecha') || str_contains($heading, 'Vencimiento') ? 22 : 18),
            ];
        }

        return [new ReportExport('Padrón', $columns, [self::EXAMPLE], []), new class implements FromArray, WithTitle, WithColumnWidths, WithStyles {
            public function title(): string
            {
                return 'Instrucciones';
            }

            public function array(): array
            {
                return [
                    ['Cómo llenar la plantilla del padrón'],
                    ['1. Una fila = un afiliado con hasta un vehículo. Borre la fila de ejemplo antes de importar.'],
                    ['2. Columnas obligatorias: CI, Nombres, Apellido paterno, Apellido materno, Teléfono, Fecha de nacimiento, Fecha de afiliación y Estado.'],
                    ['3. Estado: activo, inactivo o suspendido.'],
                    ['4. Fechas: formato dd/mm/aaaa o fecha de Excel.'],
                    ['5. Correo: opcional. Si falta se crea como CI@afiliados.sindicato.local.'],
                    ['6. Licencia: opcional; si indica el Nro. de licencia, el Vencimiento es obligatorio.'],
                    ['7. Vehículo: si llena uno de Placa, Marca, Modelo o RUAT, debe llenar los cuatro. La placa se guarda en mayúsculas y sin guiones.'],
                    ['8. Varios vehículos: repita el mismo CI en la fila siguiente y llene SOLO los datos del vehículo adicional.'],
                    ['9. No se importa nada si hay un error: se muestra la fila, la columna y el motivo. Un CI, placa, RUAT, licencia o correo que ya exista es un error.'],
                    ['10. Las contraseñas no se importan: cada afiliado define la suya con «Olvidé mi contraseña».'],
                ];
            }

            public function columnWidths(): array
            {
                return ['A' => 140];
            }

            public function styles(Worksheet $sheet): array
            {
                return [1 => ['font' => ['bold' => true, 'size' => 13]]];
            }
        }];
    }
}
