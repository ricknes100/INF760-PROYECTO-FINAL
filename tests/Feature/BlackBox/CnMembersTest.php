<?php

use App\Models\Member;
use App\Models\Person;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../Helpers/blackbox.php';
require_once __DIR__.'/../../Helpers/assignments.php';

beforeEach(function () {
    cnSetup();
    Storage::fake('local');
    $this->secretary = cnUser('secretary');
});

const CN_MEMBERS = 'Afiliados';

function cnMemberPayload(array $over = []): array
{
    static $n = 0;
    $n++;

    return $over + [
        'ci' => (string) (5000000 + $n), 'name' => 'Pedro', 'first_surname' => 'Mamani', 'second_surname' => 'Quispe',
        'phone' => '70000000', 'email' => "afiliado$n@bb.test", 'birth_date' => '1985-03-10', 'affiliation_date' => today()->toDateString(),
        'status' => 'inactivo', 'license_number' => "BB-LIC-$n", 'expiration_date' => today()->addYears(2)->toDateString(),
    ];
}

function cnPostMember(array $payload): array
{
    return cnResult(test()->actingAs(test()->secretary)->from('/members')->post('/members', $payload));
}

dataset('cn_member_required', [
    'CN-49 sin CI' => ['CN-49', 'ci'], 'CN-50 sin nombres' => ['CN-50', 'name'],
    'CN-51 sin apellido paterno' => ['CN-51', 'first_surname'], 'CN-52 sin apellido materno' => ['CN-52', 'second_surname'],
    'CN-53 sin teléfono' => ['CN-53', 'phone'], 'CN-54 sin correo' => ['CN-54', 'email'],
    'CN-55 sin fecha de nacimiento' => ['CN-55', 'birth_date'], 'CN-56 sin fecha de afiliación' => ['CN-56', 'affiliation_date'],
    'CN-57 sin estado' => ['CN-57', 'status'],
]);

it('exige los campos obligatorios del afiliado', function (string $id, string $field) {
    $payload = cnMemberPayload();
    unset($payload[$field]);

    cnVerdict(CN_MEMBERS, 'Partición de equivalencia (campo obligatorio)', $id, "falta $field", [$field], cnPostMember($payload));
})->with('cn_member_required');

dataset('cn_member_limits', [
    'CN-58 CI de 20 (límite)' => ['CN-58', 'ci', 20, 'ok'], 'CN-59 CI de 21 (límite +1)' => ['CN-59', 'ci', 21, ['ci']],
    'CN-60 nombres de 30 (límite)' => ['CN-60', 'name', 30, 'ok'], 'CN-61 nombres de 31 (límite +1)' => ['CN-61', 'name', 31, ['name']],
    'CN-62 apellido paterno de 31' => ['CN-62', 'first_surname', 31, ['first_surname']], 'CN-63 apellido materno de 31' => ['CN-63', 'second_surname', 31, ['second_surname']],
    'CN-64 teléfono de 20 (límite)' => ['CN-64', 'phone', 20, 'ok'], 'CN-65 teléfono de 21 (límite +1)' => ['CN-65', 'phone', 21, ['phone']],
    'CN-66 licencia de 20 (límite)' => ['CN-66', 'license_number', 20, 'ok'], 'CN-67 licencia de 21 (límite +1)' => ['CN-67', 'license_number', 21, ['license_number']],
]);

it('respeta los máximos de longitud de la persona y la licencia', function (string $id, string $field, int $len, array|string $expect) {
    $value = $field === 'ci' || $field === 'phone' || $field === 'license_number' ? str_repeat('7', $len) : str_repeat('A', $len);

    cnVerdict(CN_MEMBERS, 'Valores límite', $id, "$field de $len caracteres", $expect, cnPostMember(cnMemberPayload([$field => $value])));
})->with('cn_member_limits');

it('CN-68 CI duplicado', function () {
    cnPostMember(cnMemberPayload(['ci' => '4444444']));

    cnVerdict(CN_MEMBERS, 'Partición de equivalencia (inválida)', 'CN-68', 'CI ya registrado', ['ci'], cnPostMember(cnMemberPayload(['ci' => '4444444'])));
    expect(Person::where('ci', '4444444')->count())->toBe(1);
});

it('CN-69 correo duplicado', function () {
    cnPostMember(cnMemberPayload(['email' => 'repetido@bb.test']));

    cnVerdict(CN_MEMBERS, 'Partición de equivalencia (inválida)', 'CN-69', 'correo ya registrado', ['email'], cnPostMember(cnMemberPayload(['email' => 'repetido@bb.test'])));
});

it('CN-70 licencia duplicada', function () {
    cnPostMember(cnMemberPayload(['license_number' => 'LIC-DUP']));

    cnVerdict(CN_MEMBERS, 'Partición de equivalencia (inválida)', 'CN-70', 'número de licencia ya registrado', ['license_number'], cnPostMember(cnMemberPayload(['license_number' => 'LIC-DUP'])));
});

dataset('cn_member_values', [
    'CN-71 correo sin formato' => ['CN-71', 'Partición de equivalencia', 'correo "sin-formato"', ['email' => 'sin-formato'], ['email']],
    'CN-72 estado inválido' => ['CN-72', 'Partición de equivalencia', 'estado "baja"', ['status' => 'baja'], ['status']],
    'CN-73 estado activo' => ['CN-73', 'Partición de equivalencia', 'estado "activo"', ['status' => 'activo'], 'ok'],
    'CN-74 estado suspendido' => ['CN-74', 'Partición de equivalencia', 'estado "suspendido"', ['status' => 'suspendido'], 'ok'],
    'CN-75 fecha de nacimiento no válida' => ['CN-75', 'Partición de equivalencia', 'nacimiento "ayer"', ['birth_date' => 'ayer'], ['birth_date']],
    'CN-76 licencia sin vencimiento' => ['CN-76', 'Tabla de decisión', 'licencia con número y sin vencimiento', ['expiration_date' => ''], ['expiration_date']],
    'CN-77 sin licencia' => ['CN-77', 'Tabla de decisión', 'sin número ni vencimiento de licencia', ['license_number' => '', 'expiration_date' => ''], 'ok'],
    // Sin regla definida: MemberRules solo exige que sea una fecha (ni edad mínima ni licencia vigente). Se documenta el
    // comportamiento real y queda como observación OBS-01/OBS-02 en incidencias.md, no como falla.
    'CN-78 nacimiento hace 17 años (sin regla de edad)' => ['CN-78', 'Valores límite (sin regla definida)', 'nacimiento hace 17 años', ['birth_date' => 'MENOR17'], 'ok'],
    'CN-79 nacimiento hace 18 años (sin regla de edad)' => ['CN-79', 'Valores límite (sin regla definida)', 'nacimiento hace 18 años', ['birth_date' => 'EXACTO18'], 'ok'],
    'CN-80 licencia vencida ayer (sin regla de vigencia)' => ['CN-80', 'Valores límite (sin regla definida)', 'vencimiento de licencia = ayer', ['expiration_date' => 'AYER'], 'ok'],
    'CN-81 licencia vence mañana' => ['CN-81', 'Valores límite (sin regla definida)', 'vencimiento de licencia = mañana', ['expiration_date' => 'MANANA'], 'ok'],
]);

it('valida formato, estado y fechas del afiliado', function (string $id, string $technique, string $input, array $over, array|string $expect) {
    $over = array_map(fn ($v) => match ($v) {
        'MENOR17' => today()->subYears(17)->toDateString(),
        'EXACTO18' => today()->subYears(18)->toDateString(),
        'AYER' => today()->subDay()->toDateString(),
        'MANANA' => today()->addDay()->toDateString(),
        default => $v,
    }, $over);

    cnVerdict(CN_MEMBERS, $technique, $id, $input, $expect, cnPostMember(cnMemberPayload($over)));
})->with('cn_member_values');

// --- Foto (máx. 2 MB; JPG o PNG) ---

dataset('cn_member_photo', [
    'CN-82 foto PNG de 2 MB exactos' => ['CN-82', 'Valores límite', 'PNG de 2 097 152 bytes', 'png', 2 * CN_MB, 'foto.png', 'ok'],
    'CN-83 foto PNG de 2 MB + 1 byte' => ['CN-83', 'Valores límite', 'PNG de 2 097 153 bytes', 'png', 2 * CN_MB + 1, 'foto.png', ['photo']],
    'CN-84 foto JPG pequeña' => ['CN-84', 'Partición de equivalencia (válida)', 'JPG de 10 KB', 'jpg', 10 * CN_KB, 'foto.jpg', 'ok'],
    'CN-85 foto GIF' => ['CN-85', 'Partición de equivalencia (inválida)', 'GIF', 'gif', CN_KB, 'foto.gif', ['photo']],
    'CN-86 foto PDF' => ['CN-86', 'Partición de equivalencia (inválida)', 'PDF', 'pdf', CN_KB, 'foto.pdf', ['photo']],
    'CN-87 texto renombrado .jpg' => ['CN-87', 'Partición de equivalencia (inválida)', 'texto plano con extensión .jpg', 'txt', CN_KB, 'foto.jpg', ['photo']],
]);

it('valida tamaño, formato y contenido real de la foto', function (string $id, string $technique, string $input, string $kind, int $bytes, string $name, array|string $expect) {
    $r = cnPostMember(cnMemberPayload(['photo' => cnFile($kind, $bytes, $name)]));

    cnVerdict(CN_MEMBERS, $technique, $id, $input, $expect, $r);
})->with('cn_member_photo');

// --- Documentos (máx. 5 MB c/u, hasta 5 por alta; JPG, PNG o PDF) ---

dataset('cn_member_docs', [
    'CN-88 documento PDF de 5 MB exactos' => ['CN-88', 'Valores límite', 'PDF de 5 242 880 bytes', [['carnet', 'pdf', 5 * CN_MB, 'doc.pdf']], 'ok'],
    'CN-89 documento PDF de 5 MB + 1 byte' => ['CN-89', 'Valores límite', 'PDF de 5 242 881 bytes', [['carnet', 'pdf', 5 * CN_MB + 1, 'doc.pdf']], ['documents.0.file']],
    'CN-90 documento PNG' => ['CN-90', 'Partición de equivalencia (válida)', 'PNG de 10 KB', [['licencia', 'png', 10 * CN_KB, 'doc.png']], 'ok'],
    'CN-91 documento JPG' => ['CN-91', 'Partición de equivalencia (válida)', 'JPG de 10 KB', [['licencia', 'jpg', 10 * CN_KB, 'doc.jpg']], 'ok'],
    'CN-92 documento ejecutable .exe' => ['CN-92', 'Partición de equivalencia (inválida)', 'archivo .exe', [['otro', 'exe', CN_KB, 'virus.exe']], ['documents.0.file']],
    'CN-93 texto con extensión .pdf' => ['CN-93', 'Partición de equivalencia (inválida)', 'texto plano con extensión .pdf', [['otro', 'txt', CN_KB, 'falso.pdf']], ['documents.0.file']],
    'CN-94 HTML con extensión .png' => ['CN-94', 'Partición de equivalencia (inválida)', 'HTML con extensión .png', [['otro', 'html', CN_KB, 'x.png']], ['documents.0.file']],
    'CN-95 tipo de documento inválido' => ['CN-95', 'Partición de equivalencia (inválida)', 'tipo "pasaporte"', [['pasaporte', 'pdf', CN_KB, 'doc.pdf']], ['documents.0.type']],
    'CN-96 5 documentos (límite)' => ['CN-96', 'Valores límite', '5 documentos', array_fill(0, 5, ['otro', 'pdf', CN_KB, 'doc.pdf']), 'ok'],
    'CN-97 6 documentos (límite +1)' => ['CN-97', 'Valores límite', '6 documentos', array_fill(0, 6, ['otro', 'pdf', CN_KB, 'doc.pdf']), ['documents']],
    'CN-98 sin documentos' => ['CN-98', 'Partición de equivalencia (válida)', 'ningún documento (opcionales)', [], 'ok'],
]);

it('valida los documentos del alta de afiliado', function (string $id, string $technique, string $input, array $docs, array|string $expect) {
    $payload = cnMemberPayload(['documents' => array_map(fn ($d) => ['type' => $d[0], 'file' => cnFile($d[1], $d[2], $d[3])], $docs)]);
    $r = cnPostMember($payload);

    cnVerdict(CN_MEMBERS, $technique, $id, $input, $expect, $r);
})->with('cn_member_docs');

it('CN-99 alta rechazada no deja registros a medias (todo o nada)', function () {
    $payload = cnMemberPayload(['ci' => '3333333', 'documents' => [['type' => 'carnet', 'file' => cnFile('exe', CN_KB, 'virus.exe')]]]);
    $r = cnPostMember($payload);

    cnCheck(CN_MEMBERS, 'Partición de equivalencia (regla de negocio)', 'CN-99', 'alta con un documento inválido', 'rechazada y sin persona ni afiliado creados',
        cnOutcome($r).'; personas='.Person::where('ci', '3333333')->count().', afiliados='.Member::count(),
        $r['errors'] !== [] && Person::where('ci', '3333333')->count() === 0 && Member::count() === 0);
});

// --- Paginación: per_page 10 / 25 / 50 ---

dataset('cn_member_per_page', [
    'CN-100 per_page=10' => ['CN-100', '10', 10], 'CN-101 per_page=25' => ['CN-101', '25', 25], 'CN-102 per_page=50' => ['CN-102', '50', 50],
    'CN-103 per_page=7 (no permitido)' => ['CN-103', '7', 10], 'CN-104 per_page=100 (no permitido)' => ['CN-104', '100', 10],
    'CN-105 per_page=0' => ['CN-105', '0', 10], 'CN-106 per_page=-1' => ['CN-106', '-1', 10], 'CN-107 per_page=abc' => ['CN-107', 'abc', 10],
    'CN-108 sin per_page' => ['CN-108', '', 10],
]);

it('pagina el padrón solo con 10, 25 o 50 por página', function (string $id, string $value, int $expectedRows) {
    foreach (range(1, 55) as $i) {
        makeEligibleMember();
    }

    $url = $value === '' ? '/members' : '/members?per_page='.urlencode($value);
    $response = $this->actingAs($this->secretary)->get($url);
    $rows = count($response->viewData('page')['props']['members']['data'] ?? []);

    cnCheck(CN_MEMBERS, in_array($value, ['10', '25', '50'], true) ? 'Partición de equivalencia (válida)' : 'Partición de equivalencia (inválida)', $id,
        'GET /members'.($value === '' ? '' : "?per_page=$value").' con 55 afiliados', "$expectedRows filas", "$rows filas", $rows === $expectedRows);
})->with('cn_member_per_page');

it('CN-109 roles sin members.create no pueden dar de alta', function (string $role) {
    $r = $this->actingAs(cnUser($role))->post('/members', cnMemberPayload());

    cnCheck(CN_MEMBERS, 'Partición de equivalencia (rol)', ['manager' => 'CN-109', 'member' => 'CN-110'][$role], "rol $role hace POST /members", 'HTTP 403', 'HTTP '.$r->getStatusCode(), $r->getStatusCode() === 403);
})->with(['manager', 'member']);
