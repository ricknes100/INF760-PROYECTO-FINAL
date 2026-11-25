<?php

use App\Models\Document;
use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('local');
});

function mfUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

function mfMember(string $ci = '1111111', ?string $photo = null): Member
{
    $person = Person::create([
        'ci' => $ci, 'name' => 'Juan', 'first_surname' => 'Pérez', 'second_surname' => 'Mamani',
        'phone' => '70000000', 'photo' => $photo,
    ]);
    $license = License::create(['license_number' => "LIC$ci", 'expiration_date' => '2030-01-01']);

    return Member::create([
        'person_id' => $person->ci,
        'user_id' => mfUser('member')->id,
        'license_id' => $license->license_number,
        'birth_date' => '1985-05-05',
        'affiliation_date' => '2020-01-01',
        'status' => 'activo',
    ]);
}

/** Archivo REAL en disco (el contenido se inspecciona de verdad, a diferencia de UploadedFile::fake()). */
function mfRealFile(string $clientName, string $content, bool $test = true): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mf');
    file_put_contents($path, $content);

    return new UploadedFile($path, $clientName, null, null, $test);
}

function mfPdf(string $name = 'contrato.pdf'): UploadedFile
{
    return mfRealFile($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
}

function mfUpload($test, Member $member, UploadedFile $file, string $type = 'carnet', string $role = 'secretary')
{
    return $test->actingAs(mfUser($role))->post("/members/{$member->id}/documents", ['type' => $type, 'file' => $file]);
}

// ---------------------------------------------------------------------------
// B) Documentos: formatos aceptados
// ---------------------------------------------------------------------------

describe('documentos aceptados', function () {
    test('se aceptan JPG, PNG y PDF y se pueden volver a abrir', function (string $name, string $format, string $mime) {
        $member = mfMember();
        $file = str_ends_with($name, '.pdf') ? mfPdf($name) : UploadedFile::fake()->image($name, 40, 40);

        mfUpload($this, $member, $file)->assertSessionHasNoErrors();

        $doc = Document::first();
        expect($doc->format)->toBe($format)
            ->and($doc->name)->toBe($name)
            ->and($doc->member_id)->toBe($member->id);
        Storage::disk('local')->assertExists($doc->path);

        $admin = mfUser('admin');
        $open = $this->actingAs($admin)->get("/documents/{$doc->id}")->assertOk();
        expect($open->headers->get('Content-Type'))->toContain($mime)
            ->and($open->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($open->headers->get('X-Content-Type-Options'))->toBe('nosniff');

        $download = $this->actingAs($admin)->get("/documents/{$doc->id}/download")->assertOk();
        expect($download->headers->get('Content-Disposition'))->toStartWith('attachment');
    })->with([
        'jpg' => ['carnet.jpg', 'jpg', 'image/jpeg'],
        'jpeg' => ['carnet.jpeg', 'jpg', 'image/jpeg'],
        'png' => ['carnet.png', 'png', 'image/png'],
        'pdf' => ['contrato.pdf', 'pdf', 'application/pdf'],
    ]);

    test('el nombre guardado es aleatorio, en la carpeta del afiliado y distinto del original', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf('mi contrato secreto.pdf'));

        $doc = Document::first();
        expect($doc->path)->toStartWith("documents/{$member->id}/")
            ->and(basename($doc->path))->not->toContain('contrato')->not->toContain('secreto')
            ->and(basename($doc->path))->not->toBe('mi contrato secreto.pdf')
            ->and($doc->name)->toBe('mi contrato secreto.pdf');
    });

    test('un nombre original con separadores de ruta se guarda saneado', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf('..\\..\\evil/doc.pdf'));

        $doc = Document::first();
        expect($doc->name)->not->toContain('/')->not->toContain('\\')
            ->and($doc->path)->not->toContain('..');
    });

    test('el path interno no se envía al navegador', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());

        $props = $this->actingAs(mfUser('secretary'))->get('/members')->viewData('page')['props'];
        $docs = $props['members']['data'][0]['documents'];

        expect($docs)->toHaveCount(1)
            ->and($docs[0])->not->toHaveKey('path')
            ->and($docs[0])->toHaveKeys(['id', 'type', 'name', 'format', 'size', 'created_at']);
    });
});

// ---------------------------------------------------------------------------
// B) Documentos: formatos y tamaños rechazados
// ---------------------------------------------------------------------------

describe('documentos rechazados', function () {
    test('se rechazan .exe, .txt, .svg y .gif', function (string $name, string $content) {
        $member = mfMember();

        mfUpload($this, $member, mfRealFile($name, $content))->assertSessionHasErrors('file');

        expect(Document::count())->toBe(0)
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'exe' => ['virus.exe', "MZ\x90\x00\x03\x00\x00\x00 programa"],
        'txt' => ['notas.txt', 'texto plano'],
        'svg' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        'gif' => ['animacion.gif', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"],
    ]);

    test('un archivo llamado .jpg cuyo contenido no es una imagen se rechaza', function (string $name, string $content) {
        $member = mfMember();

        mfUpload($this, $member, mfRealFile($name, $content))->assertSessionHasErrors('file');

        expect(Document::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'texto como jpg' => ['carnet.jpg', 'esto no es una imagen'],
        'exe como png' => ['foto.png', "MZ\x90\x00\x03\x00\x00\x00"],
        'html como pdf' => ['informe.pdf', '<html><script>alert(1)</script></html>'],
    ]);

    test('un archivo de más de 5 MB se rechaza y uno de 5 MB se acepta', function () {
        $member = mfMember();

        mfUpload($this, $member, UploadedFile::fake()->create('grande.pdf', 5121, 'application/pdf'))
            ->assertSessionHasErrors('file');
        expect(Document::count())->toBe(0);

        mfUpload($this, $member, UploadedFile::fake()->create('justo.pdf', 5120, 'application/pdf'))
            ->assertSessionHasNoErrors();
        expect(Document::count())->toBe(1);
    });

    test('los mensajes de error están en español', function () {
        $member = mfMember();

        mfUpload($this, $member, mfRealFile('notas.txt', 'texto'))
            ->assertSessionHasErrors(['file' => 'El archivo debe ser JPG, PNG o PDF.']);

        mfUpload($this, $member, UploadedFile::fake()->create('grande.pdf', 6000, 'application/pdf'))
            ->assertSessionHasErrors(['file' => 'El archivo no debe superar los 5 MB.']);

        $this->actingAs(mfUser('secretary'))->post("/members/{$member->id}/documents", ['type' => 'raro'])
            ->assertSessionHasErrors([
                'type' => 'El tipo de documento no es válido.',
                'file' => 'Selecciona un archivo.',
            ]);
    });
});

// ---------------------------------------------------------------------------
// B) Documentos: permisos
// ---------------------------------------------------------------------------

describe('permisos de documentos', function () {
    test('subir exige members.edit', function (string $role, bool $allowed) {
        $member = mfMember();

        $response = mfUpload($this, $member, mfPdf(), role: $role);

        $allowed ? $response->assertSessionHasNoErrors() : $response->assertForbidden();
        expect(Document::count())->toBe($allowed ? 1 : 0);
    })->with([['admin', true], ['secretary', true], ['manager', false], ['member', false]]);

    test('un usuario sin roles no puede subir, ver ni descargar', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        $doc = Document::first();
        $nobody = User::factory()->create();

        $this->actingAs($nobody)->post("/members/{$member->id}/documents", ['type' => 'otro', 'file' => mfPdf()])->assertForbidden();
        $this->actingAs($nobody)->get("/documents/{$doc->id}")->assertForbidden();
        $this->actingAs($nobody)->get("/documents/{$doc->id}/download")->assertForbidden();
        $this->actingAs($nobody)->delete("/documents/{$doc->id}")->assertForbidden();

        expect(Document::count())->toBe(1);
    });

    test('un invitado es enviado al login', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        $doc = Document::first();
        auth()->logout();

        $this->get("/documents/{$doc->id}")->assertRedirect('/login');
        $this->get("/members/{$member->id}/photo")->assertRedirect('/login');
    });

    test('ver y descargar exigen members.view (secretario y admin sí; el gerente no)', function (string $role) {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        $doc = Document::first();

        $this->actingAs(mfUser($role))->get("/documents/{$doc->id}")->assertOk();
        $this->actingAs(mfUser($role))->get("/documents/{$doc->id}/download")->assertOk();
    })->with(['admin', 'secretary']);

    test('un afiliado abre sus propios documentos pero no los de otro', function () {
        $mine = mfMember('1111111');
        $other = mfMember('2222222');
        mfUpload($this, $mine, mfPdf('mio.pdf'));
        mfUpload($this, $other, mfPdf('ajeno.pdf'));
        $myDoc = Document::where('member_id', $mine->id)->first();
        $otherDoc = Document::where('member_id', $other->id)->first();

        $this->actingAs($mine->user)->get("/documents/{$myDoc->id}")->assertOk();
        $this->actingAs($mine->user)->get("/documents/{$myDoc->id}/download")->assertOk();
        $this->actingAs($mine->user)->get("/documents/{$otherDoc->id}")->assertForbidden();
        $this->actingAs($mine->user)->get("/documents/{$otherDoc->id}/download")->assertForbidden();
    });

    test('un afiliado no puede subir ni eliminar, ni siquiera sus propios documentos', function () {
        $mine = mfMember();
        mfUpload($this, $mine, mfPdf());
        $doc = Document::first();

        $this->actingAs($mine->user)->post("/members/{$mine->id}/documents", ['type' => 'otro', 'file' => mfPdf()])->assertForbidden();
        $this->actingAs($mine->user)->delete("/documents/{$doc->id}")->assertForbidden();

        expect(Document::count())->toBe(1);
        Storage::disk('local')->assertExists($doc->path);
    });

    test('eliminar exige members.edit; el gerente no puede', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        $doc = Document::first();

        $this->actingAs(mfUser('manager'))->delete("/documents/{$doc->id}")->assertForbidden();
        Storage::disk('local')->assertExists($doc->path);
    });
});

// ---------------------------------------------------------------------------
// B7) Archivos en disco al eliminar
// ---------------------------------------------------------------------------

describe('archivos en el disco', function () {
    test('al eliminar un documento el archivo desaparece del disco', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        mfUpload($this, $member, mfPdf('otro.pdf'));
        [$doc, $keep] = Document::orderBy('id')->get()->all();

        $this->actingAs(mfUser('secretary'))->delete("/documents/{$doc->id}")->assertSessionHasNoErrors();

        expect(Document::find($doc->id))->toBeNull();
        Storage::disk('local')->assertMissing($doc->path);
        Storage::disk('local')->assertExists($keep->path);   // el otro documento no se toca
    });

    test('al eliminar un afiliado desaparecen sus documentos y su foto, y solo los suyos', function () {
        $gone = mfMember('1111111');
        $stays = mfMember('2222222');

        $this->actingAs(mfUser('secretary'))->post('/members/'.$gone->id, [
            '_method' => 'put', 'phone' => '70000000', 'email' => $gone->user->email,
            'photo' => UploadedFile::fake()->image('yo.png', 50, 50),
        ])->assertSessionHasNoErrors();
        $goneDocs = collect([mfPdf('a.pdf'), mfPdf('b.pdf')])->each(fn ($f) => mfUpload($this, $gone, $f));
        mfUpload($this, $stays, mfPdf('c.pdf'));

        $goneFiles = Document::where('member_id', $gone->id)->pluck('path')->all();
        $gonePhoto = $gone->person->fresh()->photo;
        $staysFiles = Document::where('member_id', $stays->id)->pluck('path')->all();
        expect($goneFiles)->toHaveCount(2)->and($gonePhoto)->not->toBeNull();

        $this->actingAs(mfUser('admin'))->delete("/members/{$gone->id}")->assertSessionHasNoErrors();

        foreach ([...$goneFiles, $gonePhoto] as $path) {
            Storage::disk('local')->assertMissing($path);
        }
        foreach ($staysFiles as $path) {
            Storage::disk('local')->assertExists($path);
        }
        expect(Document::where('member_id', $gone->id)->count())->toBe(0)
            ->and(Storage::disk('local')->directoryExists("documents/{$gone->id}"))->toBeFalse()
            ->and(Storage::disk('local')->allFiles())->toHaveCount(1);
    });

    test('si el afiliado no se puede eliminar (tiene pagos) sus archivos permanecen', function () {
        $member = mfMember();
        mfUpload($this, $member, mfPdf());
        $doc = Document::first();
        $charge = App\Models\Charge::create(['name' => 'Cuota', 'amount' => 60]);
        App\Models\Payment::create([
            'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => 60,
            'payment_method' => 'efectivo', 'date' => '2026-03-05', 'status' => 'realizado',
        ]);

        $this->actingAs(mfUser('admin'))->delete("/members/{$member->id}")->assertSessionHasErrors('member');

        expect(Document::count())->toBe(1);
        Storage::disk('local')->assertExists($doc->path);
    });
});

// ---------------------------------------------------------------------------
// A) Foto
// ---------------------------------------------------------------------------

function mfCreatePayload(array $override = []): array
{
    return array_merge([
        'ci' => '7654321', 'name' => 'Ana', 'first_surname' => 'Quispe', 'second_surname' => 'Flores',
        'phone' => '71111111', 'email' => 'ana@example.com', 'birth_date' => '1990-01-01',
        'affiliation_date' => '2026-01-01', 'status' => 'activo',
        'license_number' => 'LIC7654321', 'expiration_date' => '2030-01-01',
    ], $override);
}

describe('foto del afiliado', function () {
    test('se registra con foto JPG o PNG, guardada con nombre aleatorio en el disco privado', function (string $name) {
        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => UploadedFile::fake()->image($name, 80, 80)]))
            ->assertSessionHasNoErrors();

        $photo = Person::find('7654321')->photo;
        expect($photo)->toStartWith('photos/')
            ->and(basename($photo))->not->toContain(pathinfo($name, PATHINFO_FILENAME));
        Storage::disk('local')->assertExists($photo);
    })->with(['retrato.jpg', 'retrato.png']);

    test('se puede registrar sin foto', function () {
        $this->actingAs(mfUser('secretary'))->post('/members', mfCreatePayload())->assertSessionHasNoErrors();

        expect(Person::find('7654321')->photo)->toBeNull();
    });

    test('se rechazan .gif, .svg, .pdf, .exe, un .jpg falso y una foto mayor de 2 MB', function (UploadedFile|Closure $file) {
        $file = $file instanceof Closure ? $file() : $file;

        $this->actingAs(mfUser('secretary'))->post('/members', mfCreatePayload(['photo' => $file]))->assertSessionHasErrors('photo');

        expect(Person::find('7654321'))->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'gif' => [fn () => mfRealFile('a.gif', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;")],
        'svg' => [fn () => mfRealFile('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')],
        'pdf' => [fn () => mfPdf('a.pdf')],
        'exe' => [fn () => mfRealFile('a.exe', "MZ\x90\x00\x03")],
        'jpg falso' => [fn () => mfRealFile('a.jpg', 'no soy una imagen')],
        'más de 2 MB' => [fn () => UploadedFile::fake()->image('grande.jpg', 100, 100)->size(2049)],
    ]);

    test('una foto de exactamente 2 MB se acepta', function () {
        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => UploadedFile::fake()->image('justa.jpg', 100, 100)->size(2048)]))
            ->assertSessionHasNoErrors();
    });

    test('los mensajes de error de la foto están en español', function () {
        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => mfRealFile('a.gif', 'GIF89a')]))
            ->assertSessionHasErrors(['photo' => 'La foto debe ser JPG o PNG.']);

        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => UploadedFile::fake()->image('g.jpg')->size(3000)]))
            ->assertSessionHasErrors(['photo' => 'La foto no debe superar los 2 MB.']);
    });
    test('al reemplazar la foto se borra el archivo anterior', function () {
        $member = mfMember();
        $url = "/members/{$member->id}";
        $payload = ['_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email];

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => UploadedFile::fake()->image('uno.jpg', 60, 60)]);
        $first = $member->person->fresh()->photo;
        Storage::disk('local')->assertExists($first);

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => UploadedFile::fake()->image('dos.png', 60, 60)]);
        $second = $member->person->fresh()->photo;

        expect($second)->not->toBe($first);
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists($second);
        expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    });

    test('al quitar la foto se borra el archivo y la ruta', function () {
        $member = mfMember();
        $url = "/members/{$member->id}";
        $payload = ['_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email];

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => UploadedFile::fake()->image('uno.jpg', 60, 60)]);
        $path = $member->person->fresh()->photo;

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['remove_photo' => true])->assertSessionHasNoErrors();

        expect($member->person->fresh()->photo)->toBeNull();
        Storage::disk('local')->assertMissing($path);
    });

    test('editar sin tocar la foto la conserva', function () {
        $member = mfMember();
        $url = "/members/{$member->id}";
        $payload = ['_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email];

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => UploadedFile::fake()->image('uno.jpg', 60, 60)]);
        $path = $member->person->fresh()->photo;

        $this->actingAs(mfUser('secretary'))->post($url, ['phone' => '71234567'] + $payload);

        expect($member->person->fresh()->photo)->toBe($path)->and($member->person->fresh()->phone)->toBe('71234567');
        Storage::disk('local')->assertExists($path);
    });

    test('una foto inválida al editar no cambia ni borra la foto actual', function () {
        $member = mfMember();
        $url = "/members/{$member->id}";
        $payload = ['_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email];

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => UploadedFile::fake()->image('uno.jpg', 60, 60)]);
        $path = $member->person->fresh()->photo;

        $this->actingAs(mfUser('secretary'))->post($url, $payload + ['photo' => mfRealFile('x.jpg', 'falsa')])->assertSessionHasErrors('photo');

        expect($member->person->fresh()->photo)->toBe($path);
        Storage::disk('local')->assertExists($path);
    });

    test('la foto se sirve por una ruta protegida y la URL aparece en el listado', function () {
        $member = mfMember();
        $this->actingAs(mfUser('secretary'))->post("/members/{$member->id}", [
            '_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email,
            'photo' => UploadedFile::fake()->image('uno.jpg', 60, 60),
        ]);

        $props = $this->actingAs(mfUser('secretary'))->get('/members')->viewData('page')['props'];
        $row = $props['members']['data'][0];
        expect($row['photo_url'])->toContain("/members/{$member->id}/photo?v=")
            ->and(json_encode($row['person']))->toContain('"photo":"photos\\/');   // solo la ruta, nunca el archivo

        $response = $this->actingAs(mfUser('secretary'))->get("/members/{$member->id}/photo")->assertOk();
        expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($response->headers->get('Cache-Control'))->toContain('private');

        // Sin permiso: denegado. El propio afiliado: permitido. Otro afiliado: denegado.
        $this->actingAs(User::factory()->create())->get("/members/{$member->id}/photo")->assertForbidden();
        $this->actingAs($member->user)->get("/members/{$member->id}/photo")->assertOk();
        $other = mfMember('2222222');
        $this->actingAs($other->user)->get("/members/{$member->id}/photo")->assertForbidden();
    });

    test('sin foto la ruta responde 404 y photo_url es null', function () {
        $member = mfMember();

        $this->actingAs(mfUser('secretary'))->get("/members/{$member->id}/photo")->assertNotFound();
        $props = $this->actingAs(mfUser('secretary'))->get('/members')->viewData('page')['props'];
        expect($props['members']['data'][0]['photo_url'])->toBeNull();
    });

    test('un registro fallido no deja la foto en el disco', function () {
        $this->actingAs(mfUser('secretary'))->post('/members', mfCreatePayload([
            'photo' => UploadedFile::fake()->image('uno.jpg', 60, 60),
            'email' => 'no-es-un-correo',
        ]))->assertSessionHasErrors('email');

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });
});

// ---------------------------------------------------------------------------
// Errores de subida de PHP: se informa la causa REAL (no siempre es el tamaño)
// ---------------------------------------------------------------------------

describe('errores de subida de PHP', function () {
    /** Archivo que PHP marcó con un error de subida (isValid() = false). */
    function mfBrokenUpload(string $name, int $errorCode): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'mf');
        file_put_contents($path, '');

        return new UploadedFile($path, $name, null, $errorCode, true);
    }

    test('el límite de PHP se explica con upload_max_filesize, no como un error de la foto', function () {
        Log::spy();

        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => mfBrokenUpload('foto.jpg', UPLOAD_ERR_INI_SIZE)]))
            ->assertSessionHasErrors('photo');

        $message = session('errors')->get('photo')[0];
        expect($message)->toContain('upload_max_filesize')->toContain(ini_get('upload_max_filesize'))->toContain('2 MB');

        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn ($msg, $ctx) => $msg === 'Subida rechazada por PHP' && $ctx['codigo_error'] === UPLOAD_ERR_INI_SIZE && $ctx['campo'] === 'photo'
        );
        expect(Person::find('7654321'))->toBeNull();
    });

    test('cada error de PHP da su propio mensaje, también en documentos y al editar', function (int $code, string $expected) {
        $member = mfMember();

        mfUpload($this, $member, mfBrokenUpload('contrato.pdf', $code))
            ->assertSessionHasErrors('file');
        expect(session('errors')->get('file')[0])->toContain($expected);

        $this->actingAs(mfUser('secretary'))->post("/members/{$member->id}", [
            '_method' => 'put', 'phone' => '70000000', 'email' => $member->user->email,
            'photo' => mfBrokenUpload('foto.png', $code),
        ])->assertSessionHasErrors('photo');
        expect(session('errors')->get('photo')[0])->toContain($expected);

        expect(Document::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'más grande que upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 'upload_max_filesize'],
        'subida interrumpida' => [UPLOAD_ERR_PARTIAL, 'se interrumpió'],
        'sin carpeta temporal' => [UPLOAD_ERR_NO_TMP_DIR, 'carpeta temporal'],
        'no se pudo escribir' => [UPLOAD_ERR_CANT_WRITE, 'escribir el archivo temporal'],
    ]);

    test('una imagen válida menor de 2 MB no se ve afectada', function () {
        $this->actingAs(mfUser('secretary'))
            ->post('/members', mfCreatePayload(['photo' => UploadedFile::fake()->image('ok.jpg', 100, 100)->size(1900)]))
            ->assertSessionHasNoErrors();

        expect(Person::find('7654321')->photo)->not->toBeNull();
    });
});