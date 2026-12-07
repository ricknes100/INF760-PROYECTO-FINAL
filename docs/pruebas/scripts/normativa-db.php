<?php

/*
 * Comprobaciones de normativa sobre la base e2e y el código (solo lectura salvo inserciones que DEBEN fallar y
 * se revierten en una transacción). Deja docs/pruebas/normativa-db.json.
 *
 *   APP_ENV=e2e php docs/pruebas/scripts/normativa-db.php
 */
putenv('APP_ENV=e2e');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'e2e';
$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$db = (string) config('database.connections.'.config('database.default').'.database');
if (! str_ends_with(str_replace('\\', '/', $db), 'database/e2e.sqlite')) {
    exit("Se niega a correr: la base no es e2e ($db)\n");
}

$out = [];

// Contraseñas cifradas
$hashes = DB::table('users')->pluck('password');
$out['passwords'] = [
    'usuarios' => $hashes->count(),
    'con_bcrypt_$2y$' => $hashes->filter(fn ($h) => str_starts_with($h, '$2y$'))->count(),
    'en_texto_plano' => $hashes->filter(fn ($h) => ! str_starts_with($h, '$2y$') && ! str_starts_with($h, '$argon'))->count(),
    'ejemplo' => substr($hashes->first(), 0, 7).'…(60 caracteres)',
    'bcrypt_rounds' => config('hashing.bcrypt.rounds'), 'driver' => config('hashing.driver'),
];

// Integridad: llaves foráneas y únicos
$fk = [];
$unique = [];
foreach (DB::select("select name from sqlite_master where type='table' and name not like 'sqlite_%'") as $t) {
    $n = count(DB::select("pragma foreign_key_list('{$t->name}')"));
    if ($n) {
        $fk[$t->name] = $n;
    }
    foreach (DB::select("pragma index_list('{$t->name}')") as $i) {
        if ($i->unique && $i->origin !== 'pk') {
            $unique[$t->name][] = collect(DB::select("pragma index_info('{$i->name}')"))->pluck('name')->implode('+');
        }
    }
}
$out['integridad'] = [
    'foreign_keys_activadas' => (int) DB::select('pragma foreign_keys')[0]->foreign_keys,
    'tablas_con_fk' => count($fk), 'fk_total' => array_sum($fk),
    'tablas_con_unicos' => count($unique), 'unicos_total' => array_sum(array_map('count', $unique)),
    'unicos_clave' => array_intersect_key($unique, array_flip(['people', 'members', 'vehicles', 'licenses', 'users', 'stops', 'lines', 'segments'])),
];

// Pruebas reales de violación (se revierten)
$attempts = [];
$try = function (string $label, callable $fn) use (&$attempts) {
    DB::beginTransaction();
    try {
        $fn();
        $attempts[$label] = 'ACEPTADO (no hay restricción)';
    } catch (Throwable $e) {
        $attempts[$label] = 'RECHAZADO: '.preg_replace('/\s+/', ' ', substr($e->getMessage(), 0, 90));
    }
    DB::rollBack();
};
$ci = DB::table('people')->value('ci');
$try('CI duplicado en people', fn () => DB::table('people')->insert(['ci' => $ci, 'name' => 'X', 'first_surname' => 'X', 'second_surname' => 'X', 'phone' => '1']));
$plate = DB::table('vehicles')->value('plate');
$try('placa duplicada en vehicles', fn () => DB::table('vehicles')->insert(['member_id' => DB::table('members')->value('id'), 'plate' => $plate, 'brand' => 'x', 'model' => 'x', 'ruat' => 'otro', 'available' => 1]));
$try('correo duplicado en users', fn () => DB::table('users')->insert(['name' => 'x', 'email' => DB::table('users')->value('email'), 'password' => 'x']));
$try('vehículo con afiliado inexistente (FK)', fn () => DB::table('vehicles')->insert(['member_id' => 99999999, 'plate' => 'FK-1', 'brand' => 'x', 'model' => 'x', 'ruat' => 'fk1', 'available' => 1]));
$try('pago con cobro inexistente (FK)', fn () => DB::table('payments')->insert(['member_id' => DB::table('members')->value('id'), 'charge_id' => 99999999, 'amount' => 1, 'payment_method' => 'efectivo', 'date' => '2026-01-01', 'status' => 'pendiente']));
$try('borrar persona con afiliado (FK restrict)', fn () => DB::table('people')->where('ci', DB::table('members')->value('person_id'))->delete());
$out['integridad']['intentos_de_violacion'] = $attempts;

// Auditoría: ¿quién modificó qué?
$composer = file_get_contents($root.'/composer.json');
$out['auditoria'] = [
    'paquete_de_auditoria_en_composer' => (bool) preg_match('/activitylog|laravel-auditing|owen-it/i', $composer),
    'tablas_de_auditoria' => collect(DB::select("select name from sqlite_master where type='table'"))->pluck('name')->filter(fn ($n) => preg_match('/audit|activity|log|history/i', $n))->values()->all(),
    'columnas_de_autoria' => [
        'payment_transactions.registered_by' => in_array('registered_by', array_column(DB::select("pragma table_info('payment_transactions')"), 'name')),
        'assignment_generations.user_id' => in_array('user_id', array_column(DB::select("pragma table_info('assignment_generations')"), 'name')),
        'minutes.user_id' => in_array('user_id', array_column(DB::select("pragma table_info('minutes')"), 'name')),
    ],
];
$logs = 0;
$files = 0;
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/app', FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->getExtension() === 'php') {
        $files++;
        $logs += preg_match_all('/Log::(info|warning|notice)\(/', file_get_contents($f->getPathname()));
    }
}
$out['auditoria']['llamadas_Log_en_app'] = $logs;
$byController = [];
foreach (glob($root.'/app/Http/Controllers/*.php') as $f) {
    $n = preg_match_all('/Log::(info|warning)\(/', file_get_contents($f));
    if ($n) {
        $byController[basename($f, '.php')] = $n;
    }
}
$out['auditoria']['controladores_que_registran'] = $byController;
$out['auditoria']['controladores_total'] = count(glob($root.'/app/Http/Controllers/*Controller.php'));

// Respaldo
$out['respaldo'] = [
    'archivos_en_database_backups' => array_map('basename', glob($root.'/database/backups/*') ?: []),
    'paquete_de_respaldo_en_composer' => (bool) preg_match('/laravel-backup/i', $composer),
    'tarea_programada_de_respaldo' => (bool) preg_match('/backup/i', file_get_contents($root.'/routes/console.php')),
    'comandos_artisan_de_respaldo' => array_values(array_filter(array_keys(Artisan::all()), fn ($c) => preg_match('/backup/i', $c))),
    'README_documenta_respaldo_de_la_base' => (bool) preg_match('/(respaldo|backup|copia de seguridad) (de|del|de la) (la )?(base|bd|datos)|sqlite.*(respald|backup)|database\/backups/i', file_get_contents($root.'/README.md')),
    'backups_ignorados_por_git' => (bool) preg_match('/\.sqlite/', file_get_contents($root.'/database/.gitignore')),
];

// Sesión y depuración (configuración del entorno e2e y valores por defecto del repositorio)
$example = file_get_contents($root.'/.env.example');
$out['configuracion'] = [
    'e2e' => ['APP_DEBUG' => config('app.debug'), 'APP_ENV' => config('app.env'), 'SESSION_LIFETIME_min' => config('session.lifetime'), 'session.http_only' => config('session.http_only'), 'session.same_site' => config('session.same_site'), 'session.secure' => config('session.secure'), 'session.encrypt' => config('session.encrypt')],
    '.env.example' => collect(['APP_DEBUG', 'APP_ENV', 'SESSION_LIFETIME', 'SESSION_SECURE_COOKIE', 'SESSION_ENCRYPT', 'BCRYPT_ROUNDS'])->mapWithKeys(fn ($k) => [$k => preg_match("/^$k=(.*)$/m", $example, $m) ? trim($m[1]) : '(no definido)'])->all(),
    'rutas_register' => collect(Route::getRoutes())->filter(fn ($r) => str_contains($r->uri(), 'register'))->count(),
    'storage_link_public' => is_link($root.'/public/storage') || is_dir($root.'/public/storage'),
    'disco_local_root' => config('filesystems.disks.local.root'), 'disco_local_visibility' => config('filesystems.disks.local.visibility') ?? 'private',
];

file_put_contents($root.'/docs/pruebas/normativa-db.json', json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
