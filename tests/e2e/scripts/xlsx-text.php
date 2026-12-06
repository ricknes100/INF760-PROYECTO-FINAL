<?php

// Lee un .xlsx (ZipArchive) y devuelve JSON con el texto de sus celdas: sirve para comprobar el CONTENIDO exportado.
$z = new ZipArchive;
if ($z->open($argv[1]) !== true) {
    fwrite(STDERR, 'no se pudo abrir el .xlsx');
    exit(1);
}
$strings = (string) $z->getFromName('xl/sharedStrings.xml');
$sheet = (string) $z->getFromName('xl/worksheets/sheet1.xml');
echo json_encode([
    'entries' => $z->numFiles,
    'strings' => strip_tags(str_replace('</si>', "\n", $strings)),
    'sheet_bytes' => strlen($sheet),
    'rows' => substr_count($sheet, '<row'),
], JSON_UNESCAPED_UNICODE);
