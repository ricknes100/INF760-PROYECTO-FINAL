<?php

namespace Database\Seeders;

use App\Models\License;
use App\Models\Member;
use App\Models\Person;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AssignmentGenerator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * 500 afiliados con su propio usuario SOLO para la prueba de carga (JMeter): cada hilo inicia sesión una vez
 * con su cuenta y así no se choca con el límite de intentos de login (5 por correo + IP).
 *
 *   php artisan db:seed --class=LoadTestSeeder --env=e2e --force
 *
 * Se niega a correr fuera de APP_ENV=e2e o si la base no es database/e2e.sqlite. Es idempotente: no duplica.
 * Cuentas: load001@load.test … load500@load.test, con la misma contraseña de prueba que E2eSeeder.
 */
class LoadTestSeeder extends Seeder
{
    public const COUNT = 500;

    public function run(): void
    {
        $database = str_replace('\\', '/', (string) config('database.connections.'.config('database.default').'.database'));

        if (! app()->environment('e2e') || ! str_ends_with($database, 'database/e2e.sqlite')) {
            throw new \RuntimeException('LoadTestSeeder solo corre con APP_ENV=e2e y la base database/e2e.sqlite (actual: '.app()->environment()." / $database).");
        }

        $hash = Hash::make(E2eSeeder::PASSWORD);   // un solo hash: bcrypt de 500 contraseñas tardaría minutos

        DB::transaction(function () use ($hash) {
            for ($i = 1; $i <= self::COUNT; $i++) {
                $n = str_pad((string) $i, 3, '0', STR_PAD_LEFT);
                $email = "load$n@load.test";

                if (User::where('email', $email)->exists()) {
                    continue;
                }

                $user = User::create(['name' => "Carga $n", 'email' => $email, 'password' => $hash, 'active' => true, 'must_change_password' => false]);
                $user->syncRoles('member');

                $ci = (string) (8000000 + $i);
                Person::create(['ci' => $ci, 'name' => 'Carga', 'first_surname' => "Prueba$n", 'second_surname' => 'Sintetico', 'phone' => '7'.str_pad((string) $i, 7, '0', STR_PAD_LEFT)]);
                License::create(['license_number' => "LIC-LOAD-$n", 'expiration_date' => '2030-01-01']);
                $member = Member::create([
                    'person_id' => $ci, 'user_id' => $user->id, 'license_id' => "LIC-LOAD-$n",
                    'birth_date' => '1985-05-05', 'affiliation_date' => '2020-01-01', 'status' => 'activo',
                ]);
                Vehicle::create(['member_id' => $member->id, 'plate' => "LOAD-$n", 'brand' => 'Toyota Hiace', 'model' => '2015', 'ruat' => "RUAT-LOAD-$n", 'available' => true]);
            }
        });

        // Línea de hoy para todos (regenera la asignación: "Mi línea de hoy" muestra datos reales).
        app(AssignmentGenerator::class)->regenerate(today(), User::where('email', 'admin@e2e.test')->firstOrFail());
    }
}
