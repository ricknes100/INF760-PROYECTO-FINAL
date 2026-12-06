<?php

use App\Models\Member;
use App\Models\Person;
use App\Support\PadronImporter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_IMPORT = 'Importar padrón';
const CN_XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

beforeEach(function () {
    cnSetup();
    Storage::fake('local');
    $this->secretary = cnUser('secretary');
});

function cnFixture(string $name): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'cn').'.xlsx';
    copy(__DIR__.'/../../Fixtures/'.$name, $path);

    return new UploadedFile($path, $name, CN_XLSX_MIME, null, true);
}

function cnImport(UploadedFile|null $file, $actor = null)
{
    return test()->actingAs($actor ?? test()->secretary)->postJson('/members/import', $file ? ['file' => $file] : []);
}

it('CN-128 archivo válido: importa afiliados y vehículos', function () {
    $response = cnImport(cnFixture('padron-valido.xlsx'));

    cnCheck(CN_IMPORT, 'Partición de equivalencia (válida)', 'CN-128', 'padron-valido.xlsx', 'HTTP 200 con resumen y afiliados creados',
        'HTTP '.$response->getStatusCode().'; afiliados='.Member::count().'; '.($response->json('message') ?? ''), $response->getStatusCode() === 200 && Member::count() > 0);
});

it('CN-129 archivo defectuoso: no se importa nada (todo o nada)', function () {
    $response = cnImport(cnFixture('padron-defectuoso.xlsx'));

    cnCheck(CN_IMPORT, 'Partición de equivalencia (inválida)', 'CN-129', 'padron-defectuoso.xlsx (filas con errores)', 'HTTP 422, import_errors y 0 afiliados',
        'HTTP '.$response->getStatusCode().'; errores='.($response->json('error_count') ?? 0).'; afiliados='.Member::count(),
        $response->getStatusCode() === 422 && ($response->json('error_count') ?? 0) > 0 && Member::count() === 0 && Person::count() === 0);
});

it('CN-130 reimportar el mismo padrón no duplica ni sobrescribe', function () {
    cnImport(cnFixture('padron-valido.xlsx'))->assertOk();
    $before = Member::count();

    $second = cnImport(cnFixture('padron-valido.xlsx'));

    cnCheck(CN_IMPORT, 'Partición de equivalencia (regla de negocio)', 'CN-130', 'mismo archivo válido por segunda vez', 'HTTP 422 y mismo número de afiliados',
        'HTTP '.$second->getStatusCode()."; afiliados antes=$before, después=".Member::count(), $second->getStatusCode() === 422 && Member::count() === $before);
});

it('CN-131 sin archivo', function () {
    $r = cnImport(null);

    cnCheck(CN_IMPORT, 'Partición de equivalencia (inválida)', 'CN-131', 'POST sin archivo', 'HTTP 422 con error en file', 'HTTP '.$r->getStatusCode().'; errores='.implode(',', array_keys($r->json('errors') ?? [])),
        $r->getStatusCode() === 422 && $r->json('errors.file') !== null);
});

dataset('cn_import_bad_files', [
    'CN-132 texto renombrado .xlsx' => ['CN-132', 'texto plano con extensión .xlsx', 'padron.xlsx', 'texto'],
    'CN-133 CSV' => ['CN-133', 'archivo .csv', 'padron.csv', "ci,nombre\n1,Juan\n"],
    'CN-134 PDF renombrado .xlsx' => ['CN-134', 'PDF con extensión .xlsx', 'padron.xlsx', "%PDF-1.4\n%%EOF"],
]);

it('rechaza archivos que no son un .xlsx real', function (string $id, string $input, string $name, string $content) {
    $path = tempnam(sys_get_temp_dir(), 'cn');
    file_put_contents($path, $content);
    $r = cnImport(new UploadedFile($path, $name, str_ends_with($name, '.csv') ? 'text/csv' : CN_XLSX_MIME, null, true));

    cnCheck(CN_IMPORT, 'Partición de equivalencia (inválida)', $id, $input, 'HTTP 422 con error en file y 0 afiliados', 'HTTP '.$r->getStatusCode().'; afiliados='.Member::count(),
        $r->getStatusCode() === 422 && $r->json('errors.file') !== null && Member::count() === 0);
})->with('cn_import_bad_files');

it('CN-135 libro con solo encabezados (sin filas de datos)', function () {
    $sheet = ($book = new Spreadsheet)->getActiveSheet();
    foreach (array_values(PadronImporter::COLUMNS) as $i => $title) {
        $sheet->setCellValue([$i + 1, 1], $title);
    }
    $path = tempnam(sys_get_temp_dir(), 'cn').'.xlsx';
    (new Xlsx($book))->save($path);

    $r = cnImport(new UploadedFile($path, 'vacio.xlsx', CN_XLSX_MIME, null, true));

    cnCheck(CN_IMPORT, 'Valores límite (0 filas)', 'CN-135', 'solo la fila de encabezados', 'HTTP 422 «no tiene filas de datos»', 'HTTP '.$r->getStatusCode().'; '.$r->json('message'),
        $r->getStatusCode() === 422 && Member::count() === 0);
});

it('límite de tamaño del padrón: 5 MB y 5 MB + 1 KB', function (string $id, int $kb, bool $tooBig) {
    $r = cnImport(UploadedFile::fake()->create('padron.xlsx', $kb, CN_XLSX_MIME));
    $message = (string) ($r->json('errors.file.0') ?? '');
    $rejectedBySize = str_contains($message, 'superar');

    cnCheck(CN_IMPORT, 'Valores límite', $id, "archivo de $kb KB",
        $tooBig ? 'rechazado por tamaño («no debe superar los 5 MB»)' : 'no rechazado por tamaño (falla después por contenido)',
        $message === '' ? 'HTTP '.$r->getStatusCode() : $message, $rejectedBySize === $tooBig);
})->with(['CN-136 5120 KB (límite)' => ['CN-136', 5120, false], 'CN-137 5121 KB (límite +1)' => ['CN-137', 5121, true]]);

it('roles sin members.create no pueden importar', function (string $role, string $id) {
    $r = cnImport(cnFixture('padron-valido.xlsx'), cnUser($role));

    cnCheck(CN_IMPORT, 'Partición de equivalencia (rol)', $id, "rol $role importa el padrón", 'HTTP 403 y 0 afiliados', 'HTTP '.$r->getStatusCode().'; afiliados='.Member::count(), $r->getStatusCode() === 403 && Member::count() === 0);
})->with([['manager', 'CN-138'], ['member', 'CN-139']]);

it('CN-140 la plantilla se descarga como .xlsx', function () {
    $r = $this->actingAs($this->secretary)->get('/members/import/template');

    cnCheck(CN_IMPORT, 'Partición de equivalencia (válida)', 'CN-140', 'GET plantilla', 'HTTP 200 application/vnd.openxmlformats...', 'HTTP '.$r->getStatusCode().'; '.$r->headers->get('Content-Type'),
        $r->getStatusCode() === 200 && str_contains((string) $r->headers->get('Content-Type'), 'spreadsheetml'));
});
