<?php

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\MemberRules;
use App\Support\PadronImporter;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once __DIR__.'/../Helpers/reports.php';

const IM_XLSX_MIME = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

function imUser(string $role = 'secretary'): User
{
    return User::factory()->create()->assignRole($role);
}

/** Copia temporal de un archivo de tests/Fixtures (no se toca el original). */
function imFixture(string $name = 'padron-valido.xlsx'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'im').'.xlsx';
    copy(__DIR__.'/../Fixtures/'.$name, $path);

    return new UploadedFile($path, $name, IM_XLSX_MIME, null, true);
}

/** Libro .xlsx con el formato de la plantilla; cada fila es un arreglo campo => valor. */
function imBook(array $rows, ?array $headers = null): UploadedFile
{
    $headers ??= array_values(PadronImporter::COLUMNS);
    $fields = array_keys(PadronImporter::COLUMNS);

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    foreach ($headers as $i => $title) {
        $sheet->setCellValue([$i + 1, 1], $title);
    }
    foreach ($rows as $r => $row) {
        foreach ($fields as $c => $field) {
            if (array_key_exists($field, $row) && $row[$field] !== null) {
                $cell = [$c + 1, $r + 2];
                $value = $row[$field];
                is_string($value) && str_starts_with($value, '=')
                    ? $sheet->setCellValue($cell, $value)   // una fórmula real de Excel
                    : $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }
    }

    $path = tempnam(sys_get_temp_dir(), 'im').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, 'padron.xlsx', IM_XLSX_MIME, null, true);
}

/** Fila válida por defecto; $over cambia campos. */
function imRow(int $n, array $over = []): array
{
    return $over + [
        'ci' => (string) (4000000 + $n), 'name' => "Nombre$n", 'first_surname' => 'Paterno', 'second_surname' => 'Materno',
        'phone' => '7000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'birth_date' => '01/02/1980', 'affiliation_date' => '03/04/2020',
        'status' => 'activo', 'email' => null, 'license_number' => null, 'expiration_date' => null,
        'plate' => "PL-$n", 'brand' => 'Toyota', 'model' => '2015', 'ruat' => "RU$n",
    ];
}

function imPost($test, User $user, UploadedFile $file)
{
    return $test->actingAs($user)->postJson(route('members.import'), ['file' => $file]);
}

function imCounts(): array
{
    return [
        'people' => Person::count(), 'members' => Member::count(), 'users' => User::role('member')->count(),
        'licenses' => License::count(), 'vehicles' => Vehicle::count(),
    ];
}

// ---------------------------------------------------------------------------
// Archivo válido
// ---------------------------------------------------------------------------

describe('archivo válido', function () {
    it('crea exactamente los afiliados, usuarios, licencias y vehículos esperados', function () {
        $before = imCounts();

        imPost($this, imUser(), imFixture())
            ->assertOk()
            ->assertJsonPath('summary', ['members' => 5, 'vehicles' => 5])
            ->assertJsonPath('message', 'Padrón importado: 5 afiliados y 5 vehículos.');

        $after = imCounts();
        expect($after['people'] - $before['people'])->toBe(5)
            ->and($after['members'] - $before['members'])->toBe(5)
            ->and($after['users'] - $before['users'])->toBe(5)
            ->and($after['licenses'] - $before['licenses'])->toBe(3)
            ->and($after['vehicles'] - $before['vehicles'])->toBe(5);

        $p1 = Person::find('3000001');
        expect($p1->name)->toBe('Ñandú José')->and($p1->first_surname)->toBe('Peña')->and($p1->second_surname)->toBe('Quispe')
            ->and($p1->phone)->toBe('70111111');

        $m1 = Member::where('person_id', '3000001')->first();
        expect($m1->status)->toBe('activo')
            ->and($m1->birth_date->toDateString())->toBe('1980-05-12')          // fecha de Excel
            ->and($m1->affiliation_date->toDateString())->toBe('2020-03-01')    // dd/mm/yyyy
            ->and($m1->license_id)->toBe('LIC-0001')
            ->and(License::find('LIC-0001')->expiration_date->toDateString())->toBe('2030-01-31')
            ->and($m1->user->email)->toBe('nandu.pena@example.com')
            // La placa se normaliza (mayúsculas, sin espacios ni guiones) y el 2.º vehículo viene de la fila contigua.
            ->and($m1->vehicles()->orderBy('plate')->pluck('plate')->all())->toBe(['1234ABC', '5678DEF'])
            ->and($m1->vehicles()->where('plate', '1234ABC')->first()->only(['brand', 'model', 'ruat']))->toBe(['brand' => 'Toyota', 'model' => '2015', 'ruat' => '100001']);

        $m2 = Member::where('person_id', '3000002')->first();
        expect($m2->status)->toBe('inactivo')->and($m2->birth_date->toDateString())->toBe('1975-11-03')
            ->and($m2->license_id)->toBeNull()
            ->and($m2->user->email)->toBe('3000002@afiliados.sindicato.local')    // correo generado
            ->and($m2->vehicles)->toHaveCount(1);

        $m3 = Member::where('person_id', '3000003')->first();
        expect($m3->status)->toBe('suspendido')->and($m3->vehicles)->toHaveCount(0)
            ->and(License::find('LIC-0003')->expiration_date->toDateString())->toBe('2027-12-31');

        expect(Member::where('person_id', '3000004')->first()->status)->toBe('activo');   // "Activo" en mayúscula
        expect(Person::pluck('name')->all())->toContain('Rosa Íñiga', 'Ángel Ñuflo', 'María Ángela');
    });

    it('los usuarios tienen rol member y contraseña aleatoria, nunca fija', function () {
        imPost($this, imUser(), imFixture())->assertOk();

        $users = User::whereIn('email', Member::with('user')->get()->pluck('user.email'))->get();
        expect($users)->toHaveCount(5);

        foreach ($users as $user) {
            expect($user->hasRole('member'))->toBeTrue()
                ->and(Hash::check('afiliado123', $user->password))->toBeFalse()
                ->and(Hash::check('prueba123', $user->password))->toBeFalse()
                ->and(Hash::check('password', $user->password))->toBeFalse();
        }

        // Cada afiliado tiene una contraseña distinta (aleatorias, no compartidas).
        expect($users->pluck('password')->unique())->toHaveCount(5);
    });

    it('no guarda el archivo en ningún disco', function () {
        Storage::fake('local');
        Storage::fake('public');

        imPost($this, imUser(), imFixture())->assertOk();

        expect(Storage::disk('local')->allFiles())->toBe([])->and(Storage::disk('public')->allFiles())->toBe([]);
    });

    it('la plantilla descargable tiene el mismo formato y se puede importar tal cual', function () {
        $secretary = imUser();
        $response = $this->actingAs($secretary)->get(route('members.import.template'))->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
            ->and($response->headers->get('Content-Disposition'))->toContain('plantilla-padron.xlsx');

        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        copy($response->baseResponse->getFile()->getPathname(), $path);

        $book = IOFactory::load($path);
        $sheet = $book->getSheet(0);
        expect($sheet->getTitle())->toBe('Padrón')
            ->and(array_map(fn ($c) => $sheet->getCell($c.'1')->getValue(), range('A', 'O')))->toBe(array_values(PadronImporter::COLUMNS))
            ->and($sheet->getCell('B2')->getValue())->toBe('Ñandú José')
            ->and($sheet->getCell('C2')->getValue())->toBe('Peña')
            ->and($book->getSheetCount())->toBe(2)
            ->and($book->getSheet(1)->getTitle())->toBe('Instrucciones');

        // La fila de ejemplo de la plantilla es un afiliado importable.
        imPost($this, $secretary, new UploadedFile($path, 'plantilla-padron.xlsx', IM_XLSX_MIME, null, true))
            ->assertOk()->assertJsonPath('summary', ['members' => 1, 'vehicles' => 1]);
        expect(Person::find('1234567')->name)->toBe('Ñandú José')
            ->and(Vehicle::find('1234ABC')->ruat)->toBe('12345678');
    });

    it('importa un padrón grande y reutiliza lecturas (sin consultas por fila para validar)', function () {
        $rows = array_map(fn ($n) => imRow($n), range(1, 300));

        DB::enableQueryLog();
        imPost($this, imUser(), imBook($rows))->assertOk()->assertJsonPath('summary.members', 300);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        // Las consultas de validación contra la base son fijas (una por tabla), no 300.
        expect($queries->filter(fn ($q) => str_starts_with($q, 'select "ci" from "people"'))->count())->toBe(1)
            ->and($queries->filter(fn ($q) => str_contains($q, 'from "vehicles"') && str_starts_with($q, 'select "plate"'))->count())->toBe(1);
    });
});

// ---------------------------------------------------------------------------
// Archivo defectuoso: todo o nada
// ---------------------------------------------------------------------------

describe('archivo defectuoso', function () {
    beforeEach(function () {
        // Datos previos: el CI 3100004 y la placa EXI999 ya existen.
        $existing = rpMember('3100004', 'Previo', 'Previo', 'Previo');
        Vehicle::create(['member_id' => $existing->id, 'plate' => 'EXI999', 'brand' => 'Kia', 'model' => '2010', 'ruat' => 'REXI999', 'available' => true]);
    });

    it('no crea nada y devuelve errores con la fila y la columna correctas', function () {
        $before = imCounts();

        $response = imPost($this, imUser(), imFixture('padron-defectuoso.xlsx'))->assertStatus(422);

        expect(imCounts())->toBe($before);

        $errors = collect($response->json('import_errors'));
        expect($errors->map(fn ($e) => [$e['row'], $e['column']])->all())->toBe([
            [2, 'CI'],
            [3, 'Fecha de nacimiento'],
            [4, 'Estado'],
            [7, 'CI'],
            [8, 'Placa'],
            [9, 'CI'],
            [10, 'Placa'],
        ])
            ->and($response->json('message'))->toBe('El archivo tiene 7 errores. No se importó nada.')
            ->and($response->json('error_count'))->toBe(7)
            ->and($response->json('truncated'))->toBeFalse();

        $byRow = $errors->keyBy('row');
        expect($byRow[2]['message'])->toBe('El campo CI es obligatorio.')
            ->and($byRow[3]['message'])->toBe('El campo Fecha de nacimiento no es una fecha válida.')
            ->and($byRow[3]['value'])->toBe('31/02/1980')
            ->and($byRow[4]['message'])->toContain('El campo Estado no es válido')
            ->and($byRow[4]['value'])->toBe('vigente')
            ->and($byRow[7]['message'])->toBe('El CI se repite: ya aparece en la fila 5.')
            ->and($byRow[8]['message'])->toBe('La placa se repite: ya aparece en la fila 5.')
            ->and($byRow[9]['message'])->toBe('El CI ya existe en la base de datos.')
            ->and($byRow[10]['message'])->toBe('La placa ya existe en la base de datos.');
    });

    it('importar dos veces el mismo archivo no duplica: la segunda vez todo son errores de duplicado', function () {
        $secretary = imUser();
        imPost($this, $secretary, imFixture())->assertOk();
        $afterFirst = imCounts();

        $response = imPost($this, $secretary, imFixture())->assertStatus(422);

        expect(imCounts())->toBe($afterFirst);

        $errors = collect($response->json('import_errors'));
        expect($errors)->not->toBeEmpty()
            ->and($errors->every(fn ($e) => str_contains($e['message'], 'ya existe en la base de datos')))->toBeTrue()
            ->and($errors->where('column', 'CI')->count())->toBe(5)       // los 5 afiliados
            ->and($errors->where('column', 'Placa')->count())->toBe(5)    // los 5 vehículos
            ->and($errors->where('column', 'RUAT')->count())->toBe(5)
            ->and($errors->where('column', 'Nro. de licencia')->count())->toBe(3)
            ->and($errors->where('column', 'Correo')->count())->toBe(2);   // los 2 del Excel (los generados no se repiten si el CI ya es error)
    });

    it('un error en el archivo no deja ni un solo afiliado importado aunque las demás filas sean válidas', function () {
        $rows = [imRow(1), imRow(2), imRow(3, ['status' => 'raro']), imRow(4)];
        $before = imCounts();

        imPost($this, imUser(), imBook($rows))->assertStatus(422)
            ->assertJsonPath('error_count', 1)
            ->assertJsonPath('import_errors.0.row', 4)
            ->assertJsonPath('message', 'El archivo tiene 1 error. No se importó nada.');

        expect(imCounts())->toBe($before);
    });
});

// ---------------------------------------------------------------------------
// Duplicados y normalización
// ---------------------------------------------------------------------------

describe('duplicados', function () {
    it('CI y placa repetidos dentro del archivo se rechazan (no contiguos)', function () {
        $rows = [
            imRow(1, ['ci' => '5000001', 'plate' => 'AAA-111', 'ruat' => 'R1']),
            imRow(2, ['ci' => '5000002', 'plate' => 'BBB-222', 'ruat' => 'R2']),
            imRow(3, ['ci' => '5000001', 'plate' => 'CCC-333', 'ruat' => 'R3']),      // CI repetido (fila 2), no contiguo
            imRow(4, ['ci' => '5000004', 'plate' => 'AAA 111', 'ruat' => 'R4']),      // placa repetida (fila 2)
            imRow(5, ['ci' => '5000005', 'plate' => 'EEE-555', 'ruat' => 'R2']),      // RUAT repetido (fila 3)
        ];

        $errors = collect(imPost($this, imUser(), imBook($rows))->assertStatus(422)->json('import_errors'));

        expect($errors->map(fn ($e) => [$e['row'], $e['column'], $e['message']])->all())->toBe([
            [4, 'CI', 'El CI se repite: ya aparece en la fila 2.'],
            [5, 'Placa', 'La placa se repite: ya aparece en la fila 2.'],
            [6, 'RUAT', 'El RUAT se repite: ya aparece en la fila 3.'],
        ]);
        expect(Person::count())->toBe(0);
    });

    it('un CI con espacios o ceros y una placa en minúsculas con guion se detectan como duplicados de la base', function (string $ci, string $plate) {
        $member = rpMember('123456', 'Previo', 'Previo', 'Previo');
        Vehicle::create(['member_id' => $member->id, 'plate' => 'ABC123', 'brand' => 'Kia', 'model' => '2010', 'ruat' => 'ZZ1', 'available' => true]);

        $errors = collect(imPost($this, imUser(), imBook([imRow(1, ['ci' => $ci, 'plate' => $plate])]))->assertStatus(422)->json('import_errors'));

        expect($errors->pluck('column')->all())->toBe(['CI', 'Placa'])
            ->and($errors->pluck('message')->all())->toBe(['El CI ya existe en la base de datos.', 'La placa ya existe en la base de datos.']);
    })->with([
        'espacios sobrantes' => ['  123 456 ', 'abc-123'],
        'ceros a la izquierda' => ['0123456', 'Abc 123'],
        'ceros y espacios' => [' 00 123456', ' a-b-c 1 2 3 '],
    ]);

    it('detecta licencia, RUAT y correo ya existentes', function () {
        $member = rpMember('123456', 'Previo', 'Previo', 'Previo');   // licencia L123456, correo del usuario
        Vehicle::create(['member_id' => $member->id, 'plate' => 'ABC123', 'brand' => 'Kia', 'model' => '2010', 'ruat' => 'RUAT-9', 'available' => true]);

        $row = imRow(1, ['license_number' => 'l123456', 'expiration_date' => '01/01/2030', 'ruat' => 'ruat-9', 'email' => strtoupper($member->user->email)]);
        $errors = collect(imPost($this, imUser(), imBook([$row]))->assertStatus(422)->json('import_errors'));

        expect($errors->pluck('column')->all())->toBe(['Correo', 'Nro. de licencia', 'RUAT'])
            ->and($errors->every(fn ($e) => str_contains($e['message'], 'ya existe en la base de datos')))->toBeTrue();
    });

    it('el correo generado a partir del CI que ya existe es un error de la fila', function () {
        User::factory()->create(['email' => '4000001@afiliados.sindicato.local']);

        $errors = collect(imPost($this, imUser(), imBook([imRow(1)]))->assertStatus(422)->json('import_errors'));

        expect($errors->pluck('column')->all())->toBe(['Correo'])
            ->and($errors[0]['message'])->toBe('El correo generado a partir del CI ya existe en la base de datos.');
    });
});

// ---------------------------------------------------------------------------
// Varios vehículos por afiliado (filas contiguas con el mismo CI)
// ---------------------------------------------------------------------------

describe('varios vehículos', function () {
    it('repetir el CI en filas contiguas agrega vehículos al mismo afiliado', function () {
        $rows = [
            imRow(1, ['ci' => '5100001', 'plate' => 'AAA-001', 'ruat' => 'V1']),
            ['ci' => '5100001', 'plate' => 'AAA-002', 'brand' => 'Nissan', 'model' => '2018', 'ruat' => 'V2'],
            ['ci' => ' 05100001 ', 'plate' => 'AAA-003', 'brand' => 'Kia', 'model' => '2019', 'ruat' => 'V3'],   // mismo CI con espacios y cero
            imRow(2, ['ci' => '5100002', 'plate' => 'BBB-001', 'ruat' => 'V4']),
        ];

        imPost($this, imUser(), imBook($rows))->assertOk()->assertJsonPath('summary', ['members' => 2, 'vehicles' => 4]);

        expect(Member::where('person_id', '5100001')->first()->vehicles)->toHaveCount(3)
            ->and(Member::where('person_id', '5100002')->first()->vehicles)->toHaveCount(1);
    });

    it('la fila repetida puede repetir los datos del afiliado solo si coinciden', function () {
        $first = imRow(1, ['ci' => '5100001', 'plate' => 'AAA-001', 'ruat' => 'V1']);
        $same = ['ci' => '5100001', 'name' => 'Nombre1', 'phone' => $first['phone'], 'plate' => 'AAA-002', 'brand' => 'Nissan', 'model' => '2018', 'ruat' => 'V2'];
        imPost($this, imUser(), imBook([$first, $same]))->assertOk();

        $first = imRow(2, ['ci' => '5100009', 'plate' => 'ZZZ-001', 'ruat' => 'Z1']);
        $different = ['ci' => '5100009', 'name' => 'Otro Nombre', 'plate' => 'ZZZ-009', 'brand' => 'Nissan', 'model' => '2018', 'ruat' => 'Z9'];

        $errors = collect(imPost($this, imUser(), imBook([$first, $different]))->assertStatus(422)->json('import_errors'));
        expect($errors->map(fn ($e) => [$e['row'], $e['column']])->all())->toBe([[3, 'Nombres']])
            ->and($errors[0]['message'])->toContain('No coincide con la fila 2');
    });

    it('la fila repetida exige los cuatro datos del vehículo', function () {
        $rows = [imRow(1, ['ci' => '5100001']), ['ci' => '5100001', 'plate' => 'AAA-002']];

        $errors = collect(imPost($this, imUser(), imBook($rows))->assertStatus(422)->json('import_errors'));

        expect($errors->pluck('column')->all())->toBe(['Marca', 'Modelo', 'RUAT'])
            ->and($errors->pluck('row')->unique()->all())->toBe([3]);
    });
});

// ---------------------------------------------------------------------------
// Validaciones de fila
// ---------------------------------------------------------------------------

describe('validaciones de fila', function () {
    it('valida obligatorios, longitudes, correo, licencia y vehículo incompleto', function (array $over, string $column, string $message) {
        $errors = collect(imPost($this, imUser(), imBook([imRow(1, $over)]))->assertStatus(422)->json('import_errors'));

        expect($errors->map(fn ($e) => [$e['row'], $e['column'], $e['message']])->first())->toBe([2, $column, $message]);
    })->with([
        'sin nombres' => [['name' => null], 'Nombres', 'El campo Nombres es obligatorio.'],
        'sin teléfono' => [['phone' => null], 'Teléfono', 'El campo Teléfono es obligatorio.'],
        'nombre largo' => [['name' => str_repeat('a', 31)], 'Nombres', 'El campo Nombres no debe superar los 30 caracteres.'],
        'CI largo' => [['ci' => str_repeat('1', 21)], 'CI', 'El campo CI no debe superar los 20 caracteres.'],
        'correo inválido' => [['email' => 'no-es-correo'], 'Correo', 'El correo electrónico no es válido.'],
        'fecha de afiliación inválida' => [['affiliation_date' => 'mañana'], 'Fecha de afiliación', 'El campo Fecha de afiliación no es una fecha válida.'],
        'licencia sin vencimiento' => [['license_number' => 'L-1', 'expiration_date' => null], 'Vencimiento de licencia', 'El campo Vencimiento de licencia es obligatorio cuando se indica el número de licencia.'],
        'vehículo sin marca' => [['brand' => null], 'Marca', 'El campo Marca es obligatorio.'],
        'placa larga' => [['plate' => str_repeat('A', 21)], 'Placa', 'El campo Placa no debe superar los 20 caracteres.'],
        'fórmula en un campo' => [['name' => '=1+1'], 'Nombres', 'No se permiten fórmulas: la celda no puede empezar con «=».'],
    ]);

    it('acepta fechas de Excel, dd/mm/aaaa y aaaa-mm-dd, y un estado en mayúsculas', function () {
        $rows = [
            imRow(1, ['birth_date' => '5/7/1980', 'affiliation_date' => '2021-02-03', 'status' => 'SUSPENDIDO']),
            imRow(2, ['birth_date' => '31-12-1999', 'affiliation_date' => '01.01.2020', 'status' => ' Inactivo ']),
        ];

        imPost($this, imUser(), imBook($rows))->assertOk();

        $m1 = Member::where('person_id', '4000001')->first();
        expect($m1->birth_date->toDateString())->toBe('1980-07-05')->and($m1->affiliation_date->toDateString())->toBe('2021-02-03')->and($m1->status)->toBe('suspendido');
        $m2 = Member::where('person_id', '4000002')->first();
        expect($m2->birth_date->toDateString())->toBe('1999-12-31')->and($m2->status)->toBe('inactivo');
    });

    it('normaliza espacios sobrantes en los textos y la placa a mayúsculas sin guiones', function () {
        imPost($this, imUser(), imBook([imRow(1, ['name' => '  Juan    Carlos ', 'plate' => ' ab-12 cd '])]))->assertOk();

        expect(Person::first()->name)->toBe('Juan Carlos')->and(Vehicle::first()->plate)->toBe('AB12CD');
    });

    it('un celda con fórmula real de Excel no se ejecuta: se rechaza', function () {
        $errors = collect(imPost($this, imUser(), imBook([imRow(1, ['name' => '=HYPERLINK("http://x.example","a")'])]))->assertStatus(422)->json('import_errors'));

        expect($errors->first()['column'])->toBe('Nombres')
            ->and($errors->first()['message'])->toBe('No se permiten fórmulas: la celda no puede empezar con «=».');
        expect(Person::count())->toBe(0);
    });

    it('rechaza una plantilla con columnas faltantes o en otro orden se lee por encabezado', function () {
        $headers = array_values(PadronImporter::COLUMNS);
        unset($headers[7]);   // falta "Estado"

        $errors = collect(imPost($this, imUser(), imBook([imRow(1)], array_values($headers)))->assertStatus(422)->json('import_errors'));

        expect($errors->pluck('message')->first())->toContain('Falta la columna «Estado»');
    });

    it('un archivo sin filas de datos se rechaza', function () {
        imPost($this, imUser(), imBook([]))->assertStatus(422)->assertJsonPath('message', 'El archivo no tiene filas de datos.');
    });
});

// ---------------------------------------------------------------------------
// Archivo inválido
// ---------------------------------------------------------------------------

describe('archivos no permitidos', function () {
    it('rechaza lo que no es .xlsx (un .php o .exe renombrado, otros formatos)', function (Closure $make, string $name) {
        $path = tempnam(sys_get_temp_dir(), 'bad');
        file_put_contents($path, $make());
        $before = imCounts();

        imPost($this, imUser(), new UploadedFile($path, $name, IM_XLSX_MIME, null, true))
            ->assertStatus(422)->assertJsonValidationErrors('file');

        expect(imCounts())->toBe($before);
    })->with([
        '.php renombrado a .xlsx' => [fn () => '<?php system($_GET["c"]); ?>', 'padron.xlsx'],
        '.exe renombrado a .xlsx' => [fn () => "MZ\x90\x00\x03\x00\x00\x00".str_repeat("\0", 200), 'padron.xlsx'],
        '.html renombrado a .xlsx' => [fn () => '<html><script>alert(1)</script></html>', 'padron.xlsx'],
        'extensión .php' => [fn () => file_get_contents(__DIR__.'/../Fixtures/padron-valido.xlsx'), 'padron.php'],
        'extensión .xls' => [fn () => file_get_contents(__DIR__.'/../Fixtures/padron-valido.xlsx'), 'padron.xls'],
        'extensión .csv' => [fn () => "ci;nombre\n1;a", 'padron.csv'],
    ]);

    it('rechaza un ZIP cualquiera con extensión .xlsx (no es un libro de Excel)', function () {
        $path = tempnam(sys_get_temp_dir(), 'zip').'.zip';
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE);
        $zip->addFromString('hola.txt', 'no soy un libro');
        $zip->close();

        imPost($this, imUser(), new UploadedFile($path, 'padron.xlsx', 'application/zip', null, true))
            ->assertStatus(422)->assertJsonPath('errors.file.0', 'El contenido del archivo no es un Excel .xlsx válido.');
    });

    it('rechaza archivos de más de 5 MB', function () {
        $path = tempnam(sys_get_temp_dir(), 'big').'.xlsx';
        file_put_contents($path, file_get_contents(__DIR__.'/../Fixtures/padron-valido.xlsx').str_repeat('0', 5 * 1024 * 1024 + 1024));
        $before = imCounts();

        $response = imPost($this, imUser(), new UploadedFile($path, 'padron.xlsx', IM_XLSX_MIME, null, true))->assertStatus(422);

        expect($response->json('errors.file'))->toContain('El archivo no debe superar los 5 MB.')
            ->and(imCounts())->toBe($before);
    });

    it('rechaza más de 2000 filas de datos', function () {
        $rows = array_map(fn ($n) => imRow($n), range(1, 2001));
        $before = imCounts();

        imPost($this, imUser(), imBook($rows))->assertStatus(422)
            ->assertJsonPath('import_errors.0.message', 'El archivo tiene más de 2000 filas de datos. Divídalo en varios archivos.');

        expect(imCounts())->toBe($before);
    });

    it('el archivo es obligatorio', function () {
        $this->actingAs(imUser())->postJson(route('members.import'), [])->assertStatus(422)
            ->assertJsonPath('errors.file.0', 'Selecciona el archivo .xlsx del padrón.');
    });

    it('informa la causa real si PHP rechazó la subida por tamaño', function () {
        $path = tempnam(sys_get_temp_dir(), 'ini');
        $rejected = new UploadedFile($path, 'padron.xlsx', IM_XLSX_MIME, UPLOAD_ERR_INI_SIZE, true);

        $response = imPost($this, imUser(), $rejected)->assertStatus(422);

        expect($response->json('errors.file.0'))->toContain('supera el límite de subida del servidor PHP')->toContain('5 MB');
    });
});

// ---------------------------------------------------------------------------
// Transacción
// ---------------------------------------------------------------------------

describe('transacción', function () {
    afterEach(fn () => Vehicle::flushEventListeners());

    it('si una fila falla durante la inserción, se revierte todo', function () {
        // Falla al insertar el 2.º vehículo del primer afiliado, cuando ya se guardaron persona, usuario y licencia.
        Vehicle::creating(function (Vehicle $vehicle) {
            if ($vehicle->plate === '5678DEF') {
                throw new RuntimeException('falla simulada');
            }
        });
        $before = imCounts();

        imPost($this, imUser(), imFixture())->assertStatus(500)
            ->assertJsonPath('message', 'No se pudo importar el padrón. No se guardó nada; inténtelo de nuevo.');

        expect(imCounts())->toBe($before);
    });

    it('importar en una transacción: el importador deja todo o nada a nivel de clase', function () {
        Vehicle::creating(function (Vehicle $vehicle) {
            if ($vehicle->plate === 'PL4') {
                throw new RuntimeException('falla simulada');
            }
        });
        $analysis = (new PadronImporter)->analyze(imBook(array_map(fn ($n) => imRow($n), range(1, 5)))->getRealPath());
        expect($analysis['error_count'])->toBe(0);
        $before = imCounts();

        expect(fn () => (new PadronImporter)->import($analysis['groups']))->toThrow(RuntimeException::class);

        expect(imCounts())->toBe($before);
    });
});

// ---------------------------------------------------------------------------
// Permisos
// ---------------------------------------------------------------------------

describe('permisos', function () {
    it('el gerente y el afiliado reciben 403 al importar y al bajar la plantilla', function (string $role) {
        $user = imUser($role);
        $before = imCounts();

        imPost($this, $user, imFixture())->assertForbidden();
        $this->actingAs($user)->get(route('members.import.template'))->assertForbidden();

        expect(imCounts())->toBe($before);
    })->with(['manager', 'member']);

    it('el secretario y el admin pueden importar', function (string $role) {
        $user = imUser($role);

        $this->actingAs($user)->get(route('members.import.template'))->assertOk();
        imPost($this, $user, imFixture())->assertOk()->assertJsonPath('summary.members', 5);
    })->with(['secretary', 'admin']);

    it('un invitado es redirigido al login', function () {
        $this->get(route('members.import.template'))->assertRedirect('/login');
        $this->post(route('members.import'), [])->assertRedirect('/login');
    });
});

// ---------------------------------------------------------------------------
// Contraseña del formulario y esquema
// ---------------------------------------------------------------------------

describe('formulario de afiliados', function () {
    function imFormPayload(array $over = []): array
    {
        return $over + [
            'ci' => '6000001', 'name' => 'Ana', 'first_surname' => 'Pérez', 'second_surname' => 'Ñato', 'phone' => '70000001',
            'email' => 'ana.perez@example.com', 'birth_date' => '1990-01-01', 'affiliation_date' => '2020-01-01', 'status' => 'activo',
        ];
    }

    it('crea el usuario con contraseña aleatoria, nunca la fija', function () {
        $secretary = imUser();
        $this->actingAs($secretary)->post('/members', imFormPayload())->assertSessionHasNoErrors();
        $this->actingAs($secretary)->post('/members', imFormPayload(['ci' => '6000002', 'email' => 'otra@example.com']))->assertSessionHasNoErrors();

        $a = User::where('email', 'ana.perez@example.com')->first();
        $b = User::where('email', 'otra@example.com')->first();

        expect($a->hasRole('member'))->toBeTrue()
            ->and(Hash::check('afiliado123', $a->password))->toBeFalse()
            ->and($a->password)->not->toBe($b->password);

        // El código ya no contiene ninguna contraseña fija de afiliado.
        expect(file_get_contents(app_path('Http/Controllers/MemberController.php')))->not->toContain('afiliado123')
            ->and(file_get_contents(app_path('Support/PadronImporter.php')))->not->toContain('afiliado123');
    });

    it('permite registrar un afiliado sin licencia (members.license_id admite NULL)', function () {
        $this->actingAs(imUser())->post('/members', imFormPayload())->assertSessionHasNoErrors();

        $member = Member::where('person_id', '6000001')->first();
        expect($member)->not->toBeNull()->and($member->license_id)->toBeNull();
    });

    it('valida con las reglas compartidas y mensajes en español', function () {
        $this->actingAs(imUser())->post('/members', imFormPayload(['ci' => '', 'name' => str_repeat('a', 31)]))
            ->assertSessionHasErrors(['ci' => 'El campo CI es obligatorio.', 'name' => 'El campo nombres no debe superar los 30 caracteres.']);
    });

    it('rechaza un CI, correo o placa ya registrados (las reglas unique siguen en el formulario)', function () {
        $secretary = imUser();
        $this->actingAs($secretary)->post('/members', imFormPayload())->assertSessionHasNoErrors();

        $this->actingAs($secretary)->post('/members', imFormPayload())
            ->assertSessionHasErrors(['ci' => 'El valor de CI ya está registrado.', 'email' => 'El valor de correo ya está registrado.']);
    });
});

describe('esquema alineado con las validaciones', function () {
    it('un CI, nombre, teléfono, licencia, placa, marca, modelo y RUAT de longitud máxima se guardan sin error', function () {
        $member = rpMember('1', 'X', 'X', 'X');   // para tener un afiliado y usuario

        $person = Person::create([
            'ci' => str_repeat('9', MemberRules::CI_MAX), 'name' => str_repeat('N', MemberRules::NAME_MAX),
            'first_surname' => str_repeat('P', MemberRules::NAME_MAX), 'second_surname' => str_repeat('M', MemberRules::NAME_MAX),
            'phone' => str_repeat('7', MemberRules::PHONE_MAX),
        ]);
        License::create(['license_number' => str_repeat('L', MemberRules::LICENSE_MAX), 'expiration_date' => '2030-01-01']);
        Vehicle::create([
            'member_id' => $member->id, 'plate' => str_repeat('A', MemberRules::PLATE_MAX), 'brand' => str_repeat('B', MemberRules::BRAND_MAX),
            'model' => str_repeat('M', MemberRules::MODEL_MAX), 'ruat' => str_repeat('R', MemberRules::RUAT_MAX), 'available' => true,
        ]);

        expect(Person::find(str_repeat('9', 20))->phone)->toHaveLength(20)
            ->and(Vehicle::find(str_repeat('A', 20))->ruat)->toHaveLength(50)
            ->and(License::find(str_repeat('L', 20)))->not->toBeNull();
    });

    it('en PostgreSQL las columnas se amplían al tamaño de las validaciones (SQL generado, sin servidor)', function () {
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('pgsql');

        try {
            $sql = collect(DB::connection('pgsql')->pretend(function () {
                (require database_path('migrations/2026_11_30_100000_widen_member_columns.php'))->up();
                (require database_path('migrations/2026_11_30_100100_make_members_license_id_nullable.php'))->up();
            }))->pluck('query')->implode("\n");
        } finally {
            DB::setDefaultConnection($default);
        }

        $expected = [
            'alter table "people" alter column "ci" type varchar('.MemberRules::CI_MAX.')',
            'alter table "people" alter column "name" type varchar('.MemberRules::NAME_MAX.')',
            'alter table "people" alter column "first_surname" type varchar('.MemberRules::NAME_MAX.')',
            'alter table "people" alter column "second_surname" type varchar('.MemberRules::NAME_MAX.')',
            'alter table "people" alter column "phone" type varchar('.MemberRules::PHONE_MAX.')',
            'alter table "licenses" alter column "license_number" type varchar('.MemberRules::LICENSE_MAX.')',
            'alter table "vehicles" alter column "plate" type varchar('.MemberRules::PLATE_MAX.')',
            'alter table "vehicles" alter column "brand" type varchar('.MemberRules::BRAND_MAX.')',
            'alter table "vehicles" alter column "model" type varchar('.MemberRules::MODEL_MAX.')',
            'alter table "vehicles" alter column "ruat" type varchar('.MemberRules::RUAT_MAX.')',
            'alter table "members" alter column "license_id" type varchar(255), alter column "license_id" drop not null',
        ];

        foreach ($expected as $statement) {
            expect($sql)->toContain($statement);
        }
    });

    it('members.license_id admite NULL y las claves foráneas se conservan', function () {
        $columns = collect(Schema::getColumns('members'))->keyBy('name');
        $foreign = collect(Schema::getForeignKeys('members'))->mapWithKeys(fn ($f) => [$f['columns'][0] => $f['foreign_table'].'.'.$f['foreign_columns'][0]]);

        expect($columns['license_id']['nullable'])->toBeTrue()
            ->and($foreign['person_id'])->toBe('people.ci')
            ->and($foreign['license_id'])->toBe('licenses.license_number');
    });
});
