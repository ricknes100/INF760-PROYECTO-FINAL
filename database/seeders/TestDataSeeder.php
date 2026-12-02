<?php

namespace Database\Seeders;

use App\Models\Charge;
use App\Models\License;
use App\Models\Line;
use App\Models\Minute;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Person;
use App\Models\Route;
use App\Models\Stop;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\ReceiptNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;

/**
 * Datos ficticios para DESARROLLO. Solo corre en entorno 'local'.
 *
 *   php artisan db:seed --class=TestDataSeeder
 *
 * - Independiente de DatabaseSeeder; requiere que RolePermissionSeeder ya se haya ejecutado.
 * - Idempotente: cada registro tiene una clave fija (CI, placa, nombre, observación).
 * - No modifica ni borra los usuarios existentes. No genera registros en line_member
 *   (eso lo hace el comando assignments:generate).
 *
 * Los usuarios afiliados de prueba usan el correo afiliadoNN@sindicato.test y la
 * contraseña definida en PASSWORD (solo para local).
 */
class TestDataSeeder extends Seeder
{
    private const PASSWORD = 'prueba123';

    private const DEMO_MEMBER_EMAIL = 'afiliado@sindicato.com';

    private const FIRST_NAMES = [
        'Juan Carlos', 'Marcelino', 'Eulogio', 'Fidel', 'Gregorio', 'Hilarión', 'Justo', 'Reynaldo',
        'Wilfredo', 'Ever', 'Freddy', 'Rolando', 'Nelson', 'Edgar', 'Hugo', 'Ramiro', 'Wálter',
        'Víctor', 'Rubén', 'Óscar', 'Franz', 'Delfín', 'Basilio', 'Clemente', 'Teófilo',
    ];

    private const SURNAMES = [
        'Mamani', 'Quispe', 'Condori', 'Choque', 'Flores', 'Gutiérrez', 'Colque', 'Copa', 'Huanca',
        'Mendoza', 'Vargas', 'Rojas', 'Cruz', 'Apaza', 'Ticona', 'Llanos', 'Villca', 'Challapa',
        'Cussi', 'Mita', 'Torrez', 'Ramos', 'Aruquipa', 'Callapa', 'Zárate', 'Layme', 'Poma', 'Salinas',
    ];

    /** Vehículos: [marca/tipo (brand), ...]. 'model' es el año (la columna es de 4 caracteres). */
    private const VEHICLE_BRANDS = [
        'Toyota Coaster', 'Toyota Hiace', 'Nissan Urvan', 'Mitsubishi Rosa', 'Hyundai County',
        'Mercedes Sprinter', 'Foton View', 'Kia Besta', 'Toyota Hiace', 'Hyundai H1',
    ];

    private const PLATE_LETTERS = ['PTS', 'BKM', 'HRD', 'TGL', 'NCV', 'RSD', 'FWM', 'JLB', 'CZP', 'MXA'];

    /** Estados por posición (0-based); el resto es 'activo'. */
    private const INACTIVE = [3, 11, 17];

    private const SUSPENDED = [8, 21];

    /** Paradas aproximadas de Potosí. Nombre (máx. 20 caracteres) => [lat, lng]. */
    private const STOPS = [
        'Plaza 10 Noviembre' => [-19.5836, -65.7531],
        'Casa de la Moneda' => [-19.5829, -65.7517],
        'Mercado Central' => [-19.5864, -65.7545],
        'Terminal de Buses' => [-19.5703, -65.7576],
        'Estación Ferroviaria' => [-19.5792, -65.7452],
        'Hosp. Bracamonte' => [-19.5887, -65.7551],
        'Universidad UATF' => [-19.5857, -65.7488],
        'Plaza del Minero' => [-19.5822, -65.7425],
        'Av. Villazón' => [-19.5902, -65.7493],
        'Mirador Cerro Rico' => [-19.5968, -65.7482],
    ];

    /** Líneas de ejemplo (la vuelta es la ida invertida): [id. ida, id. vuelta, color, km, paradas de la ida]. */
    private const LINES = [
        ['J', 'J', '#0ea5e9', 5.20, ['Terminal de Buses', 'Mercado Central', 'Plaza 10 Noviembre', 'Casa de la Moneda']],
        ['X', 'B', '#f97316', 4.60, ['Casa de la Moneda', 'Plaza 10 Noviembre', 'Mercado Central', 'Hosp. Bracamonte', 'Terminal de Buses']],
        ['M', 'P', '#22c55e', 6.10, ['Estación Ferroviaria', 'Plaza del Minero', 'Av. Villazón', 'Universidad UATF', 'Plaza 10 Noviembre']],
        ['Q', 'Q', '#a855f7', 7.30, ['Plaza 10 Noviembre', 'Universidad UATF', 'Av. Villazón', 'Hosp. Bracamonte', 'Mirador Cerro Rico']],
    ];

    private const CHARGES = [
        'Cuota mensual' => [60, 'Cuota mensual de afiliación'],
        'Cuota extraordinaria' => [100, 'Cuota extraordinaria aprobada en asamblea'],
        'Carnet de afiliado' => [30, 'Emisión del carnet de afiliado'],
        'Multa por inasistencia' => [50, 'Multa por inasistencia a asamblea'],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command->error('TestDataSeeder solo puede ejecutarse en el entorno "local" (actual: '.app()->environment().').');

            return;
        }

        if (! Role::where('name', 'member')->exists()) {
            $this->command->error('Falta el rol "member". Ejecuta primero: php artisan db:seed --class=RolePermissionSeeder');

            return;
        }

        DB::transaction(function () {
            $charges = $this->seedCharges();
            $members = $this->seedMembers();
            $this->seedVehicles($members);
            $this->seedPayments($members, $charges);
            $this->seedLinesRoutesStops();
            $this->seedMinutes();
        });

        $this->command->info('Datos de prueba listos. Afiliados: afiliadoNN@sindicato.test / '.self::PASSWORD
            .' (y '.self::DEMO_MEMBER_EMAIL.' con su contraseña habitual).');
    }

    // ------------------------------------------------------------------ cobros

    /** @return array<string, Charge> */
    private function seedCharges(): array
    {
        $charges = [];
        foreach (self::CHARGES as $name => [$amount, $description]) {
            $charges[$name] = Charge::firstOrCreate(['name' => $name], ['description' => $description, 'amount' => $amount]);
        }

        return $charges;
    }

    // ---------------------------------------------------------------- afiliados

    /** @return array<int, Member> */
    private function seedMembers(): array
    {
        $today = today();
        $demoUser = User::where('email', self::DEMO_MEMBER_EMAIL)->first();
        $total = count(self::FIRST_NAMES);
        $members = [];

        for ($i = 0; $i < $total; $i++) {
            $ci = (string) (4100000 + $i * 7919);        // 7 dígitos, inventados
            $firstSurname = self::SURNAMES[$i % count(self::SURNAMES)];
            $secondSurname = self::SURNAMES[($i * 7 + 3) % count(self::SURNAMES)];
            if ($secondSurname === $firstSurname) {
                $secondSurname = self::SURNAMES[($i * 7 + 4) % count(self::SURNAMES)];
            }

            $person = Person::firstOrCreate(['ci' => $ci], [
                'name' => self::FIRST_NAMES[$i],
                'first_surname' => $firstSurname,
                'second_surname' => $secondSurname,
                'phone' => '7'.str_pad((string) (1000000 + $i * 36211 % 9000000), 7, '0', STR_PAD_LEFT),
            ]);

            // Licencia: vencida, por vencer (próximas semanas) o vigente.
            $expiration = match ($i % 5) {
                1 => $today->copy()->subDays(15 + $i * 7),
                3 => $today->copy()->addDays(10 + $i),
                default => $today->copy()->addMonths(8 + $i * 2),
            };
            $license = License::firstOrCreate(['license_number' => 'L'.$ci], ['expiration_date' => $expiration->toDateString()]);

            // Edad entre 20 y 65 años; afiliación entre 2018 y 2026, nunca antes de los 18 años.
            $age = 20 + ($i * 7) % 46;
            $birth = $today->copy()->subYears($age)->subDays(($i * 13) % 300);
            $affiliation = Carbon::create(2018, 3, 1)->addDays(($i * 127 + $i * $i * 13) % 3100);
            $affiliation = $affiliation->max($birth->copy()->addYears(18))->min(Carbon::create(2026, 10, 31));

            $status = in_array($i, self::INACTIVE, true) ? 'inactivo'
                : (in_array($i, self::SUSPENDED, true) ? 'suspendido' : 'activo');

            // Si ya existe el afiliado se conserva su usuario; si no, se crea (o se enlaza el demo en la posición 0).
            $member = Member::where('person_id', $person->ci)->first();
            if (! $member) {
                $user = ($i === 0 && $demoUser && ! $demoUser->member)
                    ? $demoUser
                    : $this->memberUser($i, $person);

                $member = Member::create([
                    'person_id' => $person->ci,
                    'user_id' => $user->id,
                    'license_id' => $license->license_number,
                    'birth_date' => $birth->toDateString(),
                    'affiliation_date' => $affiliation->toDateString(),
                    'status' => $status,
                ]);
            }

            $members[$i] = $member;
        }

        return $members;
    }

    private function memberUser(int $i, Person $person): User
    {
        $user = User::firstOrCreate(
            ['email' => sprintf('afiliado%02d@sindicato.test', $i + 1)],
            ['name' => trim("{$person->name} {$person->first_surname}"), 'password' => Hash::make(self::PASSWORD)]
        );
        $user->assignRole('member');

        return $user;
    }

    // --------------------------------------------------------------- vehículos

    /** @param array<int, Member> $members */
    private function seedVehicles(array $members): void
    {
        foreach ($members as $i => $member) {
            $count = ($i % 3 === 0) ? 2 : 1;   // 1 o 2 vehículos por afiliado

            for ($v = 0; $v < $count; $v++) {
                $n = $i * 2 + $v;
                $plate = sprintf('%04d%s', 1100 + $n * 373 % 8800, self::PLATE_LETTERS[$n % count(self::PLATE_LETTERS)]);

                Vehicle::firstOrCreate(['plate' => $plate], [
                    'member_id' => $member->id,
                    'brand' => self::VEHICLE_BRANDS[$n % count(self::VEHICLE_BRANDS)],
                    'model' => (string) (2008 + ($n * 3) % 17),
                    'ruat' => sprintf('RUAT%06d', 310000 + $n * 1741),
                    'available' => ! in_array($n, [7, 14, 25], true),   // alguno inactivo
                ]);
            }
        }
    }

    // -------------------------------------------------------------------- pagos

    /**
     * Tres perfiles: al día (i%3==0), con pendientes (i%3==1) y con varios pagos
     * de la misma cuota (i%3==2). Clave de idempotencia: afiliado + cobro + observación.
     *
     * @param array<int, Member> $members
     * @param array<string, Charge> $charges
     */
    private function seedPayments(array $members, array $charges): void
    {
        $today = today();
        $registeredBy = User::where('email', 'secretario@sindicato.com')->value('id');

        foreach ($members as $i => $member) {
            $plan = []; // [cobro, meses atrás, estado]

            match ($i % 3) {
                0 => array_push($plan, ['Cuota mensual', 1, 'realizado'], ['Cuota mensual', 0, 'realizado']),
                1 => array_push($plan, ['Cuota mensual', 1, 'realizado'], ['Cuota mensual', 0, 'pendiente']),
                2 => array_push($plan, ['Cuota mensual', 2, 'realizado'], ['Cuota mensual', 1, $i % 2 ? 'pendiente' : 'realizado']),
            };
            if ($i % 3 === 2 && in_array($i, [2, 5, 8, 11, 14], true)) {
                $plan[] = ['Cuota mensual', 0, 'pendiente'];   // varios pagos del mismo cobro
            }
            if ($i % 3 === 1 && $i % 2 === 0) {
                $plan[] = ['Cuota extraordinaria', 3, $i % 4 === 0 ? 'realizado' : 'pendiente'];
            }
            if (in_array($i, [0, 6, 12], true)) {
                $plan[] = ['Carnet de afiliado', 5, 'realizado'];
            }
            if (in_array($i, [5, 14], true)) {
                $plan[] = ['Multa por inasistencia', 2, 'pendiente'];
            }

            foreach ($plan as $n => [$chargeName, $monthsAgo, $status]) {
                $charge = $charges[$chargeName];
                $date = $today->copy()->subMonthsNoOverflow($monthsAgo)->day(min(28, 3 + ($i * 5 + $n * 3) % 24));
                $date = $date->min($today)->max($member->affiliation_date);

                $payment = Payment::firstOrCreate([
                    'member_id' => $member->id,
                    'charge_id' => $charge->id,
                    'observation' => sprintf('Prueba %s %s #%d', $member->person_id, $chargeName === 'Cuota mensual' ? 'cuota' : strtolower(explode(' ', $chargeName)[0]), $n + 1),
                ], [
                    'amount' => $charge->amount,
                    'payment_method' => ($i + $n) % 3 === 0 ? 'transferencia' : 'efectivo',
                    'date' => $date->toDateString(),
                    'status' => $status,
                ]);

                $this->seedTransaction($payment, $registeredBy);
            }
        }
    }

    /**
     * Cada pago 'realizado' recibe un movimiento por el monto total (efectivo o transferencia
     * con comprobante). Idempotente: solo si el pago aún no tiene movimientos.
     */
    private function seedTransaction(Payment $payment, ?int $registeredBy): void
    {
        if ($payment->status !== 'realizado' || $payment->transactions()->exists()) {
            return;
        }

        $transfer = $payment->payment_method === 'transferencia';

        DB::transaction(fn () => PaymentTransaction::create([
            'receipt_number' => ReceiptNumber::next($payment->date),
            'payment_id' => $payment->id,
            'amount' => $payment->amount,
            'method' => $payment->payment_method,
            'reference' => $transfer ? sprintf('TR-%s-%d', $payment->member_id, $payment->id) : null,
            'date' => $payment->date->toDateString(),
            'observation' => 'Prueba',
            'registered_by' => $registeredBy,
        ]));
    }

    // ------------------------------------------------------ líneas, rutas, paradas

    private function seedLinesRoutesStops(): void
    {
        $stops = [];
        foreach (self::STOPS as $name => [$lat, $lng]) {
            $stops[$name] = Stop::firstOrCreate(['name' => $name], ['latitude' => $lat, 'longitude' => $lng]);
        }

        foreach (self::LINES as [$idaName, $vueltaName, $color, $km, $stopNames]) {
            $names = ['ida' => $idaName, 'vuelta' => $vueltaName];

            // Si algún identificador está ocupado por otra línea, no se toca nada.
            $ida = Line::where('name', $idaName)->where('direction', 'ida')->first();
            $isSample = $ida && $ida->pair?->name === $vueltaName && $ida->color === $color;
            if (! $isSample && \App\Support\LineIdentifier::takenErrors($names) !== []) {
                $this->command?->warn("Línea de ejemplo $idaName/$vueltaName omitida: sus identificadores ya están en uso.");
                continue;
            }

            $rows = [];
            foreach (['ida' => $stopNames, 'vuelta' => array_reverse($stopNames)] as $direction => $ordered) {
                $line = Line::firstOrCreate(
                    ['name' => $names[$direction], 'direction' => $direction],
                    ['color' => $color, 'active' => true]
                );
                $rows[$direction] = $line;

                // Trazo provisional uniendo las paradas; la distancia de ejemplo se conserva.
                $path = array_map(fn ($n) => ['lat' => (float) $stops[$n]->latitude, 'lng' => (float) $stops[$n]->longitude], $ordered);
                $route = Route::firstOrCreate(['line_id' => $line->id], ['distance_km' => $km, 'available' => true]);
                if (empty($route->path)) {
                    $route->update(['path' => $path]);
                }

                $last = count($ordered) - 1;
                foreach ($ordered as $order => $stopName) {
                    DB::table('route_stop')->updateOrInsert(
                        ['route_id' => $route->id, 'stop_id' => $stops[$stopName]->id],
                        [
                            'stop_type' => $order === 0 ? 'origen' : ($order === $last ? 'destino' : 'intermedio'),
                            'stop_order' => $order + 1,
                            'on_sign' => true,   // las líneas de ejemplo tienen 5 paradas o menos: todas van en el cartel
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
            }

            // Ida y vuelta quedan enlazadas como una sola línea (idempotente).
            if ($rows['ida']->fresh()->pair_id === null) {
                \App\Support\LinePairing::link($rows['ida'], $rows['vuelta']);
            }
        }
    }

    // ------------------------------------------------------------------ actas

    private const MINUTES = [
        ['Asamblea ordinaria de enero', 'ordinaria', 300, 'Informe de gestión y cuotas del primer trimestre.'],
        ['Asamblea extraordinaria por tarifas', 'extraordinaria', 150, 'Se aprobó el ajuste de la cuota extraordinaria.'],
        ['Reunión de directiva', 'directiva', 20, 'Coordinación de líneas y paradas.'],
    ];

    /** 3 actas de ejemplo con un PDF mínimo generado al momento (disco privado). Idempotente. */
    private function seedMinutes(): void
    {
        $disk = Storage::disk('local');
        $user = User::where('email', 'gerente@sindicato.com')->value('id');

        foreach (self::MINUTES as [$title, $type, $daysAgo, $description]) {
            $date = today()->subDays($daysAgo)->toDateString();
            $minute = Minute::where('title', $title)->first();

            if ($minute && $disk->exists($minute->file_path)) {
                continue;
            }

            $pdf = $this->minimalPdf($title, $date);
            $path = 'minutes/'.\Illuminate\Support\Str::random(40).'.pdf';
            $disk->put($path, $pdf);

            $data = [
                'date' => $date, 'type' => $type, 'description' => $description,
                'file_path' => $path, 'file_name' => 'acta-'.\Illuminate\Support\Str::slug($title).'.pdf',
                'file_format' => 'pdf', 'file_size' => strlen($pdf), 'user_id' => $user,
            ];

            $minute ? $minute->update($data) : Minute::create(['title' => $title] + $data);
        }
    }

    private function minimalPdf(string $title, string $date): string
    {
        // Solo ASCII y sin paréntesis ni barras, para no tener que escapar el texto del PDF.
        $text = preg_replace('/[^A-Za-z0-9 ._-]/', '', 'ACTA DE PRUEBA - '.\Illuminate\Support\Str::ascii($title).' - '.$date);
        $stream = "BT /F1 14 Tf 50 750 Td ($text) Tj ET";
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1).' /Root 1 0 R >>'."\nstartxref\n".$xref."\n%%EOF";
    }
}
