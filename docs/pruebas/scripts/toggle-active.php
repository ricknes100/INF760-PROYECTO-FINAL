<?php

/* Activa/desactiva un usuario SOLO en la base e2e (auxiliar de normativa-http.mjs).  php toggle-active.php <correo> <0|1> */
putenv('APP_ENV=e2e');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'e2e';
$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (! str_ends_with(str_replace('\\', '/', (string) config('database.connections.sqlite.database')), 'database/e2e.sqlite')) {
    exit("Se niega a correr fuera de la base e2e\n");
}
echo Illuminate\Support\Facades\DB::table('users')->where('email', $argv[1])->update(['active' => (int) $argv[2]]), " fila(s)\n";
