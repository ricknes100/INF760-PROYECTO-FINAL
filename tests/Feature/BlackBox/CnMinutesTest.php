<?php

use App\Models\Minute;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/blackbox.php';

const CN_MINUTES = 'Actas';

beforeEach(function () {
    cnSetup();
    Storage::fake('local');
    $this->manager = cnUser('manager');
});

function cnMinute(array $over = []): array
{
    return $over + ['date' => today()->subDays(3)->toDateString(), 'type' => 'ordinaria', 'title' => 'Asamblea BB', 'description' => 'Temas', 'file' => cnFile('pdf', CN_KB, 'acta.pdf')];
}

function cnPostMinute(array $payload, $actor = null): array
{
    return cnResult(test()->actingAs($actor ?? test()->manager)->from('/minutes')->post('/minutes', $payload));
}

dataset('cn_minute_file', [
    'CN-284 PDF de 1 KB' => ['CN-284', 'Partición de equivalencia (válida)', 'PDF de 1 KB', 'pdf', CN_KB, 'acta.pdf', 'ok'],
    'CN-285 PDF de 10 MB exactos' => ['CN-285', 'Valores límite', 'PDF de 10 485 760 bytes', 'pdf', 10 * CN_MB, 'acta.pdf', 'ok'],
    'CN-286 PDF de 10 MB + 1 byte' => ['CN-286', 'Valores límite', 'PDF de 10 485 761 bytes', 'pdf', 10 * CN_MB + 1, 'acta.pdf', ['file']],
    'CN-287 PDF de 10 MB - 1 byte' => ['CN-287', 'Valores límite', 'PDF de 10 485 759 bytes', 'pdf', 10 * CN_MB - 1, 'acta.pdf', 'ok'],
    'CN-288 imagen PNG' => ['CN-288', 'Partición de equivalencia (válida)', 'PNG de 10 KB', 'png', 10 * CN_KB, 'acta.png', 'ok'],
    'CN-289 imagen JPG' => ['CN-289', 'Partición de equivalencia (válida)', 'JPG de 10 KB', 'jpg', 10 * CN_KB, 'acta.jpg', 'ok'],
    'CN-290 GIF' => ['CN-290', 'Partición de equivalencia (inválida)', 'GIF', 'gif', CN_KB, 'acta.gif', ['file']],
    'CN-291 ejecutable' => ['CN-291', 'Partición de equivalencia (inválida)', 'archivo .exe', 'exe', CN_KB, 'acta.exe', ['file']],
    'CN-292 texto renombrado .pdf' => ['CN-292', 'Partición de equivalencia (inválida)', 'texto con extensión .pdf', 'txt', CN_KB, 'acta.pdf', ['file']],
    'CN-293 HTML renombrado .pdf' => ['CN-293', 'Partición de equivalencia (inválida)', 'HTML con extensión .pdf', 'html', CN_KB, 'acta.pdf', ['file']],
]);

it('valida el archivo del acta (hasta 10 MB; JPG, PNG o PDF)', function (string $id, string $technique, string $input, string $kind, int $bytes, string $name, array|string $expect) {
    cnVerdict(CN_MINUTES, $technique, $id, $input, $expect, cnPostMinute(cnMinute(['file' => cnFile($kind, $bytes, $name)])));
})->with('cn_minute_file');

it('CN-294 sin archivo', function () {
    $p = cnMinute();
    unset($p['file']);

    cnVerdict(CN_MINUTES, 'Partición de equivalencia (inválida)', 'CN-294', 'sin archivo', ['file'], cnPostMinute($p));
});

dataset('cn_minute_fields', [
    'CN-295 fecha de hoy' => ['CN-295', 'Valores límite', 'fecha = hoy', ['date' => 'HOY'], 'ok'],
    'CN-296 fecha de mañana' => ['CN-296', 'Valores límite', 'fecha = mañana', ['date' => 'MANANA'], ['date']],
    'CN-297 fecha con formato inválido' => ['CN-297', 'Partición de equivalencia (inválida)', 'fecha "06-12-2026"', ['date' => '06-12-2026'], ['date']],
    'CN-298 tipo extraordinaria' => ['CN-298', 'Partición de equivalencia (válida)', 'tipo "extraordinaria"', ['type' => 'extraordinaria'], 'ok'],
    'CN-299 tipo directiva' => ['CN-299', 'Partición de equivalencia (válida)', 'tipo "directiva"', ['type' => 'directiva'], 'ok'],
    'CN-300 tipo inválido' => ['CN-300', 'Partición de equivalencia (inválida)', 'tipo "secreta"', ['type' => 'secreta'], ['type']],
    'CN-301 título de 150 (límite)' => ['CN-301', 'Valores límite', 'título de 150 caracteres', ['title' => 'T150'], 'ok'],
    'CN-302 título de 151 (límite +1)' => ['CN-302', 'Valores límite', 'título de 151 caracteres', ['title' => 'T151'], ['title']],
    'CN-303 título vacío' => ['CN-303', 'Valores límite', 'título vacío', ['title' => ''], ['title']],
    'CN-304 descripción de 5000 (límite)' => ['CN-304', 'Valores límite', 'descripción de 5000 caracteres', ['description' => 'D5000'], 'ok'],
    'CN-305 descripción de 5001 (límite +1)' => ['CN-305', 'Valores límite', 'descripción de 5001 caracteres', ['description' => 'D5001'], ['description']],
    'CN-306 sin descripción' => ['CN-306', 'Partición de equivalencia (válida)', 'descripción vacía (opcional)', ['description' => ''], 'ok'],
]);

it('valida fecha, tipo, título y descripción del acta', function (string $id, string $technique, string $input, array $over, array|string $expect) {
    $over = array_map(fn ($v) => match ($v) {
        'HOY' => today()->toDateString(), 'MANANA' => today()->addDay()->toDateString(),
        'T150' => str_repeat('T', 150), 'T151' => str_repeat('T', 151), 'D5000' => str_repeat('D', 5000), 'D5001' => str_repeat('D', 5001),
        default => $v,
    }, $over);

    cnVerdict(CN_MINUTES, $technique, $id, $input, $expect, cnPostMinute(cnMinute($over)));
})->with('cn_minute_fields');

it('CN-307 el acta se guarda en el disco privado con nombre aleatorio', function () {
    cnPostMinute(cnMinute());
    $m = Minute::first();

    cnCheck(CN_MINUTES, 'Partición de equivalencia (regla de negocio)', 'CN-307', 'acta subida como "acta.pdf"', 'archivo en minutes/ del disco privado, nombre distinto del original',
        $m ? "file_path={$m->file_path}" : 'sin acta', $m && str_starts_with($m->file_path, 'minutes/') && ! str_contains($m->file_path, 'acta.pdf') && Storage::disk('local')->exists($m->file_path));
});

it('permisos de las actas por rol (listar, subir, descargar)', function (string $role, int $view, int $create, int $download, string $id) {
    $m = Minute::create(['date' => today()->toDateString(), 'type' => 'ordinaria', 'title' => 'X', 'file_path' => 'minutes/x.pdf', 'file_name' => 'x.pdf', 'file_format' => 'pdf', 'file_size' => 10]);
    Storage::disk('local')->put('minutes/x.pdf', "%PDF-1.4\n%%EOF");
    $u = cnUser($role);

    $v = $this->actingAs($u)->get('/minutes')->getStatusCode();
    $c = $this->actingAs($u)->post('/minutes', cnMinute())->getStatusCode();
    $d = $this->actingAs($u)->get("/minutes/{$m->id}/download")->getStatusCode();
    $createOk = $create === 200 ? $c < 400 : $c === $create;

    cnCheck(CN_MINUTES, 'Partición de equivalencia (rol)', $id, "rol $role: GET /minutes, POST /minutes, GET download", "listar $view, subir ".($create === 200 ? '302' : $create).", descargar $download",
        "listar $v, subir $c, descargar $d", $v === $view && $createOk && $d === $download);
})->with([
    ['manager', 200, 200, 200, 'CN-308'], ['admin', 200, 200, 200, 'CN-309'],
    ['secretary', 403, 403, 403, 'CN-310'], ['member', 403, 403, 403, 'CN-311'],
]);

it('CN-312 el archivo del acta no es accesible por /storage', function () {
    cnPostMinute(cnMinute());
    $m = Minute::first();

    $r = $this->get('/storage/'.$m->file_path);
    cnCheck(CN_MINUTES, 'Partición de equivalencia (regla de negocio)', 'CN-312', 'GET /storage/'.$m->file_path.' sin sesión', 'HTTP 404 (no público)', 'HTTP '.$r->getStatusCode(), $r->getStatusCode() === 404);
});
