<?php

use App\Models\Document;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('local');
    $this->secretary = User::factory()->create()->assignRole('secretary');
});

function mdPayload(array $override = []): array
{
    return array_merge([
        'ci' => '9000001', 'name' => 'Ana', 'first_surname' => 'Rojas', 'second_surname' => 'Cruz',
        'phone' => '70000000', 'email' => 'ana.rojas@example.com', 'birth_date' => '1990-01-01',
        'affiliation_date' => today()->toDateString(), 'status' => 'inactivo',
    ], $override);
}

/** Archivo REAL en disco: el contenido se inspecciona de verdad. */
function mdFile(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'md');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

function mdPdf(string $name = 'carnet.pdf'): UploadedFile
{
    return mdFile($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
}

function mdNothingCreated(): void
{
    expect(Member::count())->toBe(0)->and(Person::count())->toBe(0)->and(Document::count())->toBe(0)
        ->and(User::where('email', 'ana.rojas@example.com')->exists())->toBeFalse()
        ->and(Storage::disk('local')->allFiles())->toBe([]);
}

test('crea el afiliado con un PDF y un PNG', function () {
    $this->actingAs($this->secretary)->post('/members', mdPayload(['documents' => [
        ['type' => 'carnet', 'file' => mdPdf()],
        ['type' => 'licencia', 'file' => UploadedFile::fake()->image('licencia.png', 40, 40)],
    ]]))->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Afiliado registrado correctamente. Documentos adjuntos: 2.');

    $member = Member::sole();
    $documents = Document::orderBy('id')->get();

    expect($documents)->toHaveCount(2)
        ->and($documents->pluck('member_id')->unique()->all())->toBe([$member->id])
        ->and($documents->pluck('type')->all())->toBe(['carnet', 'licencia'])
        ->and($documents->pluck('format')->all())->toBe(['pdf', 'png']);
    $documents->each(fn ($d) => Storage::disk('local')->assertExists($d->path));
});

test('sin documentos funciona como antes', function () {
    $this->actingAs($this->secretary)->post('/members', mdPayload())
        ->assertRedirect(route('members.index'))
        ->assertSessionHas('success', 'Afiliado registrado correctamente.');

    expect(Member::count())->toBe(1)->and(Document::count())->toBe(0);
});

test('más de 5 documentos se rechaza y no se crea nada', function () {
    $documents = array_map(fn () => ['type' => 'otro', 'file' => mdPdf()], range(1, 6));

    $this->actingAs($this->secretary)->post('/members', mdPayload(['documents' => $documents]))
        ->assertSessionHasErrors(['documents' => 'Máximo 5 documentos por afiliado.']);

    mdNothingCreated();
});

test('un documento no válido se rechaza y no se crea nada', function (string $case, string $field) {
    [$type, $file] = match ($case) {
        'texto' => ['carnet', mdFile('falso.pdf', 'solo texto')],
        'exe' => ['carnet', mdFile('virus.pdf', "MZ\x90\x00\x03\x00\x00\x00")],
        'grande' => ['carnet', UploadedFile::fake()->create('grande.pdf', 5121, 'application/pdf')],
        'tipo' => ['pasaporte', mdPdf()],
    };

    $this->actingAs($this->secretary)->post('/members', mdPayload(['documents' => [['type' => $type, 'file' => $file]]]))
        ->assertSessionHasErrors($field);

    mdNothingCreated();
})->with([
    'texto con extensión pdf' => ['texto', 'documents.0.file'],
    'exe renombrado' => ['exe', 'documents.0.file'],
    'más de 5 MB' => ['grande', 'documents.0.file'],
    'tipo inválido' => ['tipo', 'documents.0.type'],
]);

test('un CI duplicado no deja archivos en el disco', function () {
    Person::create(['ci' => '9000001', 'name' => 'Otro', 'first_surname' => 'A', 'second_surname' => 'B', 'phone' => '1']);

    $this->actingAs($this->secretary)->post('/members', mdPayload(['documents' => [['type' => 'carnet', 'file' => mdPdf()]]]))
        ->assertSessionHasErrors('ci');

    expect(Member::count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
});

test('si falla a mitad de la transacción se revierte todo y se borran los archivos', function () {
    Document::creating(function (Document $document) {
        if ($document->type === 'licencia') {
            throw new RuntimeException('fallo simulado');
        }
    });

    $this->actingAs($this->secretary)->post('/members', mdPayload([
        'photo' => UploadedFile::fake()->image('foto.jpg', 40, 40),
        'documents' => [['type' => 'carnet', 'file' => mdPdf()], ['type' => 'licencia', 'file' => mdPdf('lic.pdf')]],
    ]))->assertStatus(500);

    mdNothingCreated();
});

test('una petición mayor que post_max_size vuelve al formulario con un mensaje (Inertia)', function () {
    $this->actingAs($this->secretary)->from('/members')
        ->call('POST', '/members', server: ['CONTENT_LENGTH' => 1024 ** 3, 'HTTP_X_INERTIA' => 'true'])
        ->assertRedirect('/members')
        ->assertSessionHasErrors('documents');

    $this->actingAs($this->secretary)
        ->call('POST', '/members', server: ['CONTENT_LENGTH' => 1024 ** 3])
        ->assertStatus(413);
});
