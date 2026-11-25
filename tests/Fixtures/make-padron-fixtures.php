<?php

/**
 * Regenera los archivos de prueba del padrón (mismo formato que la plantilla descargable):
 *
 *   php tests/Fixtures/make-padron-fixtures.php
 *
 * - padron-valido.xlsx: 5 afiliados con tildes y ñ (el primero con 2 vehículos en filas contiguas).
 * - padron-defectuoso.xlsx: 7 errores (ver el comentario de cada fila). Las pruebas crean antes en la
 *   base el CI 3100004 y la placa EXI999 para provocar los errores "ya existe en la base de datos".
 */

use App\Support\PadronImporter;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require __DIR__.'/../../vendor/autoload.php';

$headers = array_values(PadronImporter::COLUMNS);

/** Escribe un libro con el encabezado de la plantilla y las filas dadas (arreglos en el orden de las columnas). */
function writeBook(string $file, array $headers, array $rows): void
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Padrón');

    foreach ($headers as $i => $title) {
        $sheet->setCellValue([$i + 1, 1], $title);
    }

    foreach ($rows as $r => $row) {
        foreach ($row as $c => $value) {
            if ($value === null) {
                continue;
            }
            $cell = [$c + 1, $r + 2];
            // Los números de Excel (fechas como serie) se escriben como número; el resto, como texto.
            if (is_float($value) || is_int($value)) {
                $sheet->setCellValue($cell, $value);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            } else {
                $sheet->setCellValueExplicit($cell, (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }
    }

    (new Xlsx($spreadsheet))->save($file);
}

$serial = fn (string $ymd) => Date::PHPToExcel(new DateTime($ymd));

//            CI         Nombres          Ap. paterno  Ap. materno  Teléfono    Nacimiento                 Afiliación     Estado        Correo                  Licencia   Vencimiento             Placa        Marca     Modelo  RUAT
$valid = [
    ['3000001', 'Ñandú José',    'Peña',      'Quispe',    '70111111', $serial('1980-05-12'), '01/03/2020', 'activo',     'nandu.pena@example.com', 'LIC-0001', $serial('2030-01-31'), '1234 abc', 'Toyota',  '2015', '100001'],
    ['3000001', null,            null,        null,        null,       null,                  null,         null,         null,                     null,       null,                   '5678-def',  'Nissan',  '2018', '100002'],   // 2.º vehículo del mismo afiliado
    ['3000002', 'María Ángela',  'Condori',   'Ñacoy',     '70222222', '03/11/1975',          '15/06/2018', 'inactivo',   null,                     null,       null,                   '2468 GHI',  'Suzuki',  '2012', '100003'],
    ['3000003', 'José Luis',     'Mamani',    'Lázaro',    '70333333', '1990-02-28',          '2019-09-01', 'suspendido', 'jose.mamani@example.com', 'LIC-0003', '31/12/2027',           null,        null,      null,   null],       // sin vehículo
    ['3000004', 'Rosa Íñiga',    'Vásquez',   'Pérez',     '70444444', $serial('1985-07-07'), $serial('2021-01-10'), 'Activo', null,                   'LIC-0004', $serial('2029-05-20'), '1357-JKL',  'Hyundai', '2020', '100004'],
    ['3000005', 'Ángel Ñuflo',   'Núñez',     'Rojas',     '70555555', '20/08/1992',          '05/05/2022', 'activo',     null,                     null,       null,                   '9753 mno',  'Kia',     '2019', '100005'],
];

//            CI         Nombres        Ap. paterno  Ap. materno  Teléfono    Nacimiento    Afiliación    Estado     Correo  Licencia  Venc.   Placa       Marca     Modelo  RUAT
$defective = [
    [null,      'Sin CI',       'Pérez',     'López',     '71000001', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'AAA-001',  'Toyota', '2010', '200001'],   // fila 2: CI vacío
    ['3100010', 'Fecha mala',   'Pérez',     'López',     '71000002', '31/02/1980', '01/01/2020', 'activo',   null,   null,     null,   'AAA-002',  'Toyota', '2010', '200002'],   // fila 3: fecha de nacimiento inválida
    ['3100011', 'Estado malo',  'Pérez',     'López',     '71000003', '01/01/1980', '01/01/2020', 'vigente',  null,   null,     null,   'AAA-003',  'Toyota', '2010', '200003'],   // fila 4: estado inválido
    ['3100001', 'Original',     'Gómez',     'Ñata',      '71000004', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'DUP-111',  'Toyota', '2010', '200004'],   // fila 5: correcta (primera aparición)
    ['3100002', 'Otro',         'Gómez',     'Ñata',      '71000005', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'AAA-005',  'Toyota', '2010', '200005'],   // fila 6: correcta
    ['3100001', 'CI repetido',  'Gómez',     'Ñata',      '71000006', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'AAA-006',  'Toyota', '2010', '200006'],   // fila 7: CI repetido (fila 5), no contiguo
    ['3100003', 'Placa repetida', 'Gómez',   'Ñata',      '71000007', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'dup111',   'Toyota', '2010', '200007'],   // fila 8: placa repetida (fila 5) en minúsculas y sin guion
    ['3100004', 'CI en la base', 'Gómez',    'Ñata',      '71000008', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'AAA-008',  'Toyota', '2010', '200008'],   // fila 9: CI ya existente en la base
    ['3100005', 'Placa en la base', 'Gómez', 'Ñata',      '71000009', '01/01/1980', '01/01/2020', 'activo',   null,   null,     null,   'EXI-999',  'Toyota', '2010', '200009'],   // fila 10: placa ya existente en la base
];

writeBook(__DIR__.'/padron-valido.xlsx', $headers, $valid);
writeBook(__DIR__.'/padron-defectuoso.xlsx', $headers, $defective);

echo "Generados padron-valido.xlsx y padron-defectuoso.xlsx en ".__DIR__."\n";
