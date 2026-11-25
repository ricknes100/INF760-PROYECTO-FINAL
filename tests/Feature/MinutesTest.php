<?php

use App\Models\Minute;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('local');   // el disco PRIVADO de las actas
});

function mnUser(string $role): User
{
    return User::factory()->create()->assignRole($role);
}

/** Archivo REAL en disco (el MIME se detecta por el contenido, no por el nombre). */
function mnFile(string $content, string $name = 'acta.pdf', string $clientMime = 'application/pdf'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'mn');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, $clientMime, null, true);
}

const MN_PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF";

function mnPayload(array $over = []): array
{
    return array_merge([
        'date' => today()->subDays(3)->toDateString(),
        'type' => 'ordinaria',
        'title' => 'Asamblea de prueba',
        'description' => 'Temas tratados',
        'file' => mnFile(MN_PDF, 'Acta Original.pdf'),
    ], $over);
}

/** Acta ya guardada, con su archivo en el disco privado. */
function mnMinute(array $over = []): Minute
{
    static $seq = 0;
    $seq++;
    $path = "minutes/seed-$seq.pdf";
    Storage::disk('local')->put($path, MN_PDF);

    return Minute::create(array_merge([
        'date' => '2026-03-10', 'type' => 'ordinaria', 'title' => "Acta $seq", 'description' => null,
        'file_path' => $path, 'file_name' => "acta-$seq.pdf", 'file_format' => 'pdf', 'file_size' => strlen(MN_PDF),
        'user_id' => null,
    ], $over));
}

function mnProps($response): array
{
    return $response->viewData('page')['props'];
}

// ---------------------------------------------------------------------------
// Crear, abrir y descargar
// ---------------------------------------------------------------------------

describe('registro y acceso al archivo', function () {
    it('el gerente crea un acta con PDF: queda registrada y el archivo en el disco privado con nombre aleatorio', function () {
        $manager = mnUser('manager');

        $this->actingAs($manager)->post('/minutes', mnPayload())
            ->assertRedirect(route('minutes.index'))
            ->assertSessionHas('success', 'Acta registrada correctamente.');

        $minute = Minute::firstOrFail();
        expect($minute->title)->toBe('Asamblea de prueba')
            ->and($minute->type)->toBe('ordinaria')
            ->and($minute->date->toDateString())->toBe(today()->subDays(3)->toDateString())
            ->and($minute->file_format)->toBe('pdf')
            ->and($minute->file_name)->toBe('Acta Original.pdf')
            ->and($minute->file_size)->toBe(strlen(MN_PDF))
            ->and($minute->user_id)->toBe($manager->id);

        // Nombre aleatorio dentro de minutes/, distinto del original.
        expect($minute->file_path)->toStartWith('minutes/')
            ->and($minute->file_path)->not->toContain('Acta')
            ->and(basename($minute->file_path))->toMatch('/^[A-Za-z0-9]{40}\.pdf$/');
        Storage::disk('local')->assertExists($minute->file_path);
        expect(Storage::disk('public')->exists($minute->file_path))->toBeFalse();   // nunca en el disco público
    });

    it('abrir (show) y descargar devuelven el mismo contenido con cabeceras seguras', function () {
        $manager = mnUser('manager');
        $this->actingAs($manager)->post('/minutes', mnPayload());
        $minute = Minute::firstOrFail();

        $show = $this->actingAs($manager)->get(route('minutes.show', $minute))->assertOk();
        expect($show->streamedContent())->toBe(MN_PDF)
            ->and($show->headers->get('Content-Type'))->toStartWith('application/pdf')
            ->and($show->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($show->headers->get('X-Content-Type-Options'))->toBe('nosniff')
            ->and($show->headers->get('Cache-Control'))->toContain('no-store')
            ->and($show->headers->get('Cache-Control'))->toContain('private');

        $download = $this->actingAs($manager)->get(route('minutes.download', $minute))->assertOk();
        expect($download->streamedContent())->toBe(MN_PDF)
            ->and($download->headers->get('Content-Disposition'))->toStartWith('attachment')
            ->and($download->headers->get('Content-Disposition'))->toContain('Acta Original.pdf');
    });

    it('el Content-Type sale del formato guardado, no del que declaró el cliente', function () {
        $manager = mnUser('manager');
        // El cliente dice "text/html", pero el contenido real es un PDF.
        $this->actingAs($manager)->post('/minutes', mnPayload(['file' => mnFile(MN_PDF, 'acta.pdf', 'text/html')]))
            ->assertSessionHasNoErrors();

        $response = $this->actingAs($manager)->get(route('minutes.show', Minute::firstOrFail()));

        expect($response->headers->get('Content-Type'))->toStartWith('application/pdf');
    });

    it('si el archivo no existe en disco devuelve 404', function () {
        $minute = mnMinute();
        Storage::disk('local')->delete($minute->file_path);

        $this->actingAs(mnUser('manager'))->get(route('minutes.show', $minute))->assertNotFound();
        $this->actingAs(mnUser('manager'))->get(route('minutes.download', $minute))->assertNotFound();
    });
});

// ---------------------------------------------------------------------------
// Rechazos
// ---------------------------------------------------------------------------

describe('rechazos', function () {
    it('rechaza archivos que no son JPG, PNG o PDF (incluido un .php renombrado a .pdf)', function (Closure $make) {
        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload(['file' => $make()]))
            ->assertSessionHasErrors('file');

        expect(Minute::count())->toBe(0)
            ->and(Storage::disk('local')->allFiles('minutes'))->toBe([]);
    })->with([
        '.exe' => [fn () => mnFile("MZ\x90\x00\x03\x00\x00\x00", 'programa.exe', 'application/x-msdownload')],
        '.php renombrado a .pdf' => [fn () => mnFile('<?php system($_GET["c"]); ?>', 'acta.pdf', 'application/pdf')],
        '.html renombrado a .png' => [fn () => mnFile('<html><script>alert(1)</script></html>', 'foto.png', 'image/png')],
        '.pdf con extensión .php' => [fn () => mnFile(MN_PDF, 'acta.php', 'application/pdf')],
        'texto plano' => [fn () => mnFile('hola', 'acta.txt', 'text/plain')],
    ]);

    it('rechaza un archivo de más de 10 MB con mensaje en español', function () {
        $big = mnFile(MN_PDF.str_repeat('0', 10 * 1024 * 1024), 'grande.pdf');

        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload(['file' => $big]))
            ->assertSessionHasErrors(['file' => 'El archivo no debe superar los 10 MB.']);

        expect(Minute::count())->toBe(0);
    });

    it('acepta un archivo justo bajo los 10 MB', function () {
        $ok = mnFile(MN_PDF.str_repeat('0', 9 * 1024 * 1024), 'casi.pdf');

        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload(['file' => $ok]))->assertSessionHasNoErrors();

        expect(Minute::count())->toBe(1);
    });

    it('rechaza fecha, tipo y título inválidos', function (array $override, string $field, string $message) {
        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload($override))
            ->assertSessionHasErrors([$field => $message]);

        expect(Minute::count())->toBe(0);
    })->with([
        'fecha inválida' => [['date' => 'ayer'], 'date', 'La fecha no es válida.'],
        'fecha futura' => [fn () => ['date' => today()->addDay()->toDateString()], 'date', 'La fecha del acta no puede ser futura.'],
        'tipo no permitido' => [['type' => 'secreta'], 'type', 'El tipo de acta no es válido.'],
        'sin tipo' => [['type' => ''], 'type', 'Selecciona el tipo de acta.'],
        'sin título' => [['title' => ''], 'title', 'Ingresa el título del acta.'],
        'título largo' => [['title' => str_repeat('a', 151)], 'title', 'El título no debe superar los 150 caracteres.'],
    ]);

    it('el archivo es obligatorio al crear', function () {
        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload(['file' => null]))
            ->assertSessionHasErrors(['file' => 'Selecciona el archivo del acta.']);
    });

    it('informa la causa real si PHP rechazó la subida por tamaño', function () {
        $path = tempnam(sys_get_temp_dir(), 'mn');
        $rejected = new UploadedFile($path, 'acta.pdf', 'application/pdf', UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs(mnUser('manager'))->post('/minutes', mnPayload(['file' => $rejected]))
            ->assertSessionHasErrors('file');

        $message = session('errors')->get('file')[0];
        expect($message)->toContain('supera el límite de subida del servidor PHP')->toContain('10 MB');
    });
});

// ---------------------------------------------------------------------------
// Permisos
// ---------------------------------------------------------------------------

describe('permisos: actas solo para la Directiva y el admin', function () {
    it('el secretario y el afiliado reciben 403 en index, show y download', function (string $role) {
        $minute = mnMinute();
        $user = mnUser($role);

        $this->actingAs($user)->get('/minutes')->assertForbidden();
        $this->actingAs($user)->get(route('minutes.show', $minute))->assertForbidden();
        $this->actingAs($user)->get(route('minutes.download', $minute))->assertForbidden();
    })->with(['secretary', 'member']);

    it('el secretario y el afiliado tampoco pueden crear, editar ni eliminar', function (string $role) {
        $minute = mnMinute();
        $user = mnUser($role);

        $this->actingAs($user)->post('/minutes', mnPayload())->assertForbidden();
        $this->actingAs($user)->post(route('minutes.update', $minute), ['_method' => 'put'] + mnPayload())->assertForbidden();
        $this->actingAs($user)->delete(route('minutes.destroy', $minute))->assertForbidden();

        expect(Minute::count())->toBe(1);
    })->with(['secretary', 'member']);

    it('el menú: solo gerente y admin tienen minutes.view (el enlace "Actas" depende de ese permiso)', function (string $role, bool $sees) {
        $page = mnProps($this->actingAs(mnUser($role))->get('/dashboard'));

        expect(in_array('minutes.view', $page['auth']['user']['permissions'], true))->toBe($sees);
    })->with([
        'manager' => ['manager', true],
        'admin' => ['admin', true],
        'secretary' => ['secretary', false],
        'member' => ['member', false],
    ]);

    it('la matriz de permisos de actas: gerente y admin todos; secretario y afiliado ninguno', function () {
        $perms = ['minutes.view', 'minutes.create', 'minutes.edit', 'minutes.delete'];

        foreach (['manager', 'admin'] as $role) {
            expect(mnUser($role)->hasAllPermissions($perms))->toBeTrue();
        }
        foreach (['secretary', 'member'] as $role) {
            expect(mnUser($role)->hasAnyPermission($perms))->toBeFalse();
        }
    });

    it('un usuario sin sesión es redirigido al login', function () {
        $minute = mnMinute();

        $this->get('/minutes')->assertRedirect('/login');
        $this->get(route('minutes.show', $minute))->assertRedirect('/login');
        $this->get(route('minutes.download', $minute))->assertRedirect('/login');
        $this->post('/minutes', [])->assertRedirect('/login');
        $this->delete(route('minutes.destroy', $minute))->assertRedirect('/login');
    });

    it('la URL directa con otro rol o sin sesión nunca devuelve el archivo', function () {
        $minute = mnMinute();

        foreach (['secretary', 'member'] as $role) {
            $response = $this->actingAs(mnUser($role))->get(route('minutes.show', $minute));
            expect($response->getStatusCode())->toBe(403);
        }

        auth()->forgetGuards();
        $guest = $this->get(route('minutes.download', $minute));
        expect($guest->getStatusCode())->toBe(302);
    });

    it('no existe ninguna ruta pública que sirva el archivo', function () {
        $minute = mnMinute();

        $this->get('/storage/'.$minute->file_path)->assertNotFound();
        $this->get('/storage/minutes/'.basename($minute->file_path))->assertNotFound();
        // La ruta cruda "/minutes/<archivo>" cae en la ruta protegida (id inexistente): pide sesión, no sirve nada.
        $this->get('/'.$minute->file_path)->assertRedirect('/login');
        expect(Storage::disk('public')->exists($minute->file_path))->toBeFalse();

        // Las únicas rutas con "minutes" exigen sesión y permiso.
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'minutes'));
        expect($routes)->not->toBeEmpty();
        $routes->each(fn ($r) => expect($r->gatherMiddleware())->toContain('auth'));
        $routes->each(fn ($r) => expect(collect($r->gatherMiddleware())->contains(fn ($m) => str_starts_with($m, 'permission:minutes.')))->toBeTrue());
    });

    it('el gerente y el admin acceden', function (string $role) {
        $minute = mnMinute();
        $user = mnUser($role);

        $this->actingAs($user)->get('/minutes')->assertOk();
        $this->actingAs($user)->get(route('minutes.show', $minute))->assertOk();
        $this->actingAs($user)->get(route('minutes.download', $minute))->assertOk();
    })->with(['manager', 'admin']);
});

// ---------------------------------------------------------------------------
// Editar y eliminar
// ---------------------------------------------------------------------------

describe('editar y eliminar', function () {
    it('editar con archivo nuevo lo reemplaza y borra el anterior', function () {
        $minute = mnMinute();
        $old = $minute->file_path;
        $newContent = MN_PDF."\n% nuevo";

        $this->actingAs(mnUser('manager'))->post(route('minutes.update', $minute), [
            '_method' => 'put',
            'date' => '2026-04-01', 'type' => 'directiva', 'title' => 'Título nuevo', 'description' => 'Nueva',
            'file' => mnFile($newContent, 'nuevo.pdf'),
        ])->assertRedirect(route('minutes.index'))->assertSessionHas('success', 'Acta actualizada correctamente.');

        $minute->refresh();
        expect($minute->title)->toBe('Título nuevo')->and($minute->type)->toBe('directiva')
            ->and($minute->file_name)->toBe('nuevo.pdf')
            ->and($minute->file_path)->not->toBe($old);
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($minute->file_path);
        expect(Storage::disk('local')->get($minute->file_path))->toBe($newContent)
            ->and(Storage::disk('local')->allFiles('minutes'))->toHaveCount(1);
    });

    it('editar sin archivo conserva el actual', function () {
        $minute = mnMinute();
        $path = $minute->file_path;

        $this->actingAs(mnUser('manager'))->post(route('minutes.update', $minute), [
            '_method' => 'put', 'date' => '2026-04-01', 'type' => 'ordinaria', 'title' => 'Solo texto',
        ])->assertSessionHasNoErrors();

        expect($minute->fresh()->title)->toBe('Solo texto')->and($minute->fresh()->file_path)->toBe($path);
        Storage::disk('local')->assertExists($path);
    });

    it('si la edición con archivo nuevo es inválida, el anterior se conserva', function () {
        $minute = mnMinute();

        $this->actingAs(mnUser('manager'))->post(route('minutes.update', $minute), [
            '_method' => 'put', 'date' => '2026-04-01', 'type' => 'ordinaria', 'title' => 'X',
            'file' => mnFile('<?php echo 1;', 'malo.pdf'),
        ])->assertSessionHasErrors('file');

        Storage::disk('local')->assertExists($minute->file_path);
        expect($minute->fresh()->title)->not->toBe('X');
    });

    it('eliminar borra el registro y el archivo', function () {
        $minute = mnMinute();
        $path = $minute->file_path;

        $this->actingAs(mnUser('manager'))->delete(route('minutes.destroy', $minute))
            ->assertRedirect(route('minutes.index'))->assertSessionHas('success', 'Acta eliminada correctamente.');

        expect(Minute::count())->toBe(0);
        Storage::disk('local')->assertMissing($path);
    });

    it('quien la registró queda en user_id y si ese usuario se elimina el acta se conserva', function () {
        $manager = mnUser('manager');
        $this->actingAs($manager)->post('/minutes', mnPayload());
        $minute = Minute::firstOrFail();

        DB::table('users')->where('id', $manager->id)->delete();

        expect($minute->fresh()->user_id)->toBeNull();
    });
});

// ---------------------------------------------------------------------------
// Búsqueda
// ---------------------------------------------------------------------------

describe('búsqueda y paginación', function () {
    beforeEach(function () {
        $this->a = mnMinute(['date' => '2026-01-10', 'type' => 'ordinaria', 'title' => 'Asamblea de enero']);
        $this->b = mnMinute(['date' => '2026-02-15', 'type' => 'extraordinaria', 'title' => 'Tarifas extraordinarias']);
        $this->c = mnMinute(['date' => '2026-03-20', 'type' => 'directiva', 'title' => 'Reunión de directiva']);
        $this->d = mnMinute(['date' => '2026-03-25', 'type' => 'ordinaria', 'title' => 'Asamblea de marzo 100%']);
        $this->manager = mnUser('manager');
    });

    $titles = fn ($response) => collect(mnProps($response)['minutes']['data'])->pluck('title')->all();

    it('ordena por fecha descendente', function () use ($titles) {
        expect($titles($this->actingAs($this->manager)->get('/minutes')))->toBe([
            'Asamblea de marzo 100%', 'Reunión de directiva', 'Tarifas extraordinarias', 'Asamblea de enero',
        ]);
    });

    it('filtra por tipo', function () use ($titles) {
        expect($titles($this->actingAs($this->manager)->get('/minutes?type=ordinaria')))
            ->toBe(['Asamblea de marzo 100%', 'Asamblea de enero']);
    });

    it('filtra por fecha exacta y por rango (límites incluidos)', function () use ($titles) {
        expect($titles($this->actingAs($this->manager)->get('/minutes?date_from=2026-02-15&date_to=2026-02-15')))
            ->toBe(['Tarifas extraordinarias']);

        expect($titles($this->actingAs($this->manager)->get('/minutes?date_from=2026-02-01&date_to=2026-03-20')))
            ->toBe(['Reunión de directiva', 'Tarifas extraordinarias']);

        expect($titles($this->actingAs($this->manager)->get('/minutes?date_from=2026-03-01')))
            ->toBe(['Asamblea de marzo 100%', 'Reunión de directiva']);

        expect($titles($this->actingAs($this->manager)->get('/minutes?date_to=2026-01-31')))->toBe(['Asamblea de enero']);
    });

    it('busca por texto del título sin distinguir mayúsculas y trata % y _ como texto', function () use ($titles) {
        expect($titles($this->actingAs($this->manager)->get('/minutes?q=ASAMBLEA')))
            ->toBe(['Asamblea de marzo 100%', 'Asamblea de enero']);
        expect($titles($this->actingAs($this->manager)->get('/minutes?q='.urlencode('100%'))))->toBe(['Asamblea de marzo 100%']);
        expect($titles($this->actingAs($this->manager)->get('/minutes?q='.urlencode('%'))))->toBe(['Asamblea de marzo 100%']);
        expect($titles($this->actingAs($this->manager)->get('/minutes?q=zzz')))->toBe([]);
    });

    it('combina los filtros', function () use ($titles) {
        expect($titles($this->actingAs($this->manager)->get('/minutes?type=ordinaria&date_from=2026-03-01&q=marzo')))
            ->toBe(['Asamblea de marzo 100%']);
    });

    it('valida los filtros y devuelve los valores aplicados', function () {
        $this->actingAs($this->manager)->get('/minutes?type=secreta')->assertSessionHasErrors('type');
        $this->actingAs($this->manager)->get('/minutes?date_from=basura')->assertSessionHasErrors('date_from');
        $this->actingAs($this->manager)->get('/minutes?date_from=2026-03-01&date_to=2026-01-01')->assertSessionHasErrors('date_to');

        $props = mnProps($this->actingAs($this->manager)->get('/minutes?type=directiva&q=Reun'));
        expect($props['filters'])->toBe(['date_from' => '', 'date_to' => '', 'type' => 'directiva', 'q' => 'Reun']);
    });

    it('pagina de 15 conservando los filtros', function () {
        foreach (range(1, 20) as $i) {
            mnMinute(['date' => '2026-05-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'type' => 'directiva', 'title' => "Directiva $i"]);
        }

        $props = mnProps($this->actingAs($this->manager)->get('/minutes?type=directiva'));

        expect($props['minutes']['data'])->toHaveCount(15)
            ->and($props['minutes']['total'])->toBe(21)
            ->and($props['minutes']['next_page_url'])->toContain('type=directiva');

        $page2 = mnProps($this->actingAs($this->manager)->get('/minutes?type=directiva&page=2'));
        expect($page2['minutes']['data'])->toHaveCount(6);
    });

    it('las props de Inertia no contienen file_path', function () {
        $response = $this->actingAs($this->manager)->get('/minutes');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Minutes/Index')
            ->has('minutes.data', 4)
            ->has('minutes.data.0', fn (Assert $row) => $row
                ->hasAll(['id', 'date', 'type', 'type_label', 'title', 'description', 'file_name', 'file_format', 'file_size', 'user', 'created_at'])
                ->missing('file_path')));

        expect(json_encode($response->viewData('page')))->not->toContain('file_path')
            ->and(json_encode($response->viewData('page')))->not->toContain('minutes/seed-');
        expect(array_key_exists('file_path', $this->a->toArray()))->toBeFalse();   // $hidden
    });

    it('el listado no genera consultas N+1', function () {
        $count = function (int $extra) {
            Minute::query()->delete();
            $manager = mnUser('manager');
            foreach (range(1, $extra) as $i) {
                mnMinute(['title' => "N$i", 'user_id' => $manager->id]);
            }
            $this->actingAs($manager)->get('/minutes')->assertOk();   // calienta permisos

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($manager)->get('/minutes')->assertOk();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $queries;
        };

        expect($count(12))->toBe($count(2));
    });
});
