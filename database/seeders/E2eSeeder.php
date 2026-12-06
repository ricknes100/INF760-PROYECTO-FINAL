<?php

namespace Database\Seeders;

use App\Models\Charge;
use App\Models\License;
use App\Models\Line;
use App\Models\Member;
use App\Models\Minute;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Models\Person;
use App\Models\Segment;
use App\Models\Stop;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\AssignmentGenerator;
use App\Support\LineBuilder;
use App\Support\LinePairing;
use App\Support\MemberFiles;
use App\Support\ReceiptNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Datos SOLO para las pruebas E2E, de API y de carga (Cypress, Newman, JMeter).
 *
 *   php artisan migrate:fresh --seed --seeder=E2eSeeder --env=e2e --force
 *
 * Se niega a correr fuera de APP_ENV=e2e o si la base no es database/e2e.sqlite, para no tocar
 * jamás database.sqlite ni datos reales. Una cuenta por rol + datos mínimos (afiliado con vehículo,
 * línea con paradas, cobros con recibo, acta y asignación de hoy).
 */
class E2eSeeder extends Seeder
{
    public const PASSWORD = 'E2ePrueba2026';

    public function run(): void
    {
        $this->guard();

        $this->call(RolePermissionSeeder::class);
        // El seeder de roles crea usuarios demo (admin123...): no deben existir en la base E2E.
        User::whereIn('email', ['admin@sindicato.com', 'gerente@sindicato.com', 'secretario@sindicato.com', 'afiliado@sindicato.com'])->delete();

        $admin = $this->user('admin@e2e.test', 'Admin E2E', 'admin');
        $manager = $this->user('manager@e2e.test', 'Gerente E2E', 'manager');
        $this->user('secretary@e2e.test', 'Secretaria E2E', 'secretary');
        $this->user('inactive@e2e.test', 'Inactivo E2E', 'secretary', active: false);

        $memberOne = $this->member('member@e2e.test', '9000001', 'Marcelo', 'Quispe', 'Mamani', 'LIC-E2E-1', 'PLA-001', 'RUAT-E2E-1');
        $memberTwo = $this->member('member2@e2e.test', '9000002', 'Rosa', 'Condori', 'Flores', 'LIC-E2E-2', 'PLA-002', 'RUAT-E2E-2');

        $this->lineWithStops();
        $this->charges($memberOne, $memberTwo, $admin);
        $this->minute($manager);

        // "Mi línea de hoy": asignación cíclica de hoy.
        app(AssignmentGenerator::class)->generate(today());
    }

    private function guard(): void
    {
        $database = str_replace('\\', '/', (string) config('database.connections.'.config('database.default').'.database'));

        if (! app()->environment('e2e') || ! str_ends_with($database, 'database/e2e.sqlite')) {
            throw new \RuntimeException("E2eSeeder solo corre con APP_ENV=e2e y la base database/e2e.sqlite (actual: ".app()->environment()." / $database).");
        }
    }

    private function user(string $email, string $name, string $role, bool $active = true): User
    {
        $user = User::create([
            'name' => $name, 'email' => $email, 'password' => Hash::make(self::PASSWORD),
            'active' => $active, 'must_change_password' => false,
        ]);
        $user->syncRoles($role);

        return $user;
    }

    private function member(string $email, string $ci, string $name, string $surname, string $second, string $license, string $plate, string $ruat): Member
    {
        $user = $this->user($email, "$name $surname", 'member');
        Person::create(['ci' => $ci, 'name' => $name, 'first_surname' => $surname, 'second_surname' => $second, 'phone' => '70000'.substr($ci, -3)]);
        License::create(['license_number' => $license, 'expiration_date' => '2030-01-01']);
        $member = Member::create([
            'person_id' => $ci, 'user_id' => $user->id, 'license_id' => $license,
            'birth_date' => '1985-05-05', 'affiliation_date' => '2020-01-01', 'status' => 'activo',
        ]);
        Vehicle::create(['member_id' => $member->id, 'plate' => $plate, 'brand' => 'Toyota Hiace', 'model' => '2015', 'ruat' => $ruat, 'available' => true]);

        return $member;
    }

    /** Línea «E» (ida y vuelta) con tres paradas y un tramo entre las dos primeras. */
    private function lineWithStops(): void
    {
        $stops = [];
        foreach ([1, 2, 3] as $i) {
            $stops[] = Stop::create(['name' => "Parada E2E $i", 'latitude' => -19.58 - $i / 100, 'longitude' => -65.75 - $i / 100]);
        }

        $segment = Segment::create(['name' => 'Tramo E2E 1-2', 'origin_stop_id' => $stops[0]->id, 'destination_stop_id' => $stops[1]->id]);
        foreach ([1, 2, 3] as $i) {
            $segment->waypoints()->create([
                'position' => $i,
                'latitude' => round($stops[0]->latitude + ($stops[1]->latitude - $stops[0]->latitude) * $i / 4, 6),
                'longitude' => round($stops[0]->longitude + ($stops[1]->longitude - $stops[0]->longitude) * $i / 4, 6),
            ]);
        }

        $pair = [];
        foreach (['ida', 'vuelta'] as $direction) {
            $line = Line::create(['name' => 'E', 'direction' => $direction, 'color' => '0ea5e9', 'active' => true]);
            $ordered = $direction === 'ida' ? $stops : array_reverse($stops);
            LineBuilder::saveDirection(
                $line,
                collect($ordered)->map(fn ($s) => ['lat' => (float) $s->latitude, 'lng' => (float) $s->longitude])->all(),
                collect($ordered)->map(fn ($s) => ['id' => $s->id, 'inBanner' => true])->all()
            );
            $pair[$direction] = $line;
        }
        LinePairing::link($pair['ida'], $pair['vuelta']);
    }

    private function charges(Member $one, Member $two, User $by): void
    {
        $paid = Charge::create(['name' => 'Aporte mensual E2E', 'description' => 'Cobro ya pagado (datos de prueba)', 'amount' => 100]);
        $pending = Charge::create(['name' => 'Cuota pendiente E2E', 'description' => 'Cobro pendiente (datos de prueba)', 'amount' => 50]);

        foreach ([$one, $two] as $member) {
            $payment = $this->payment($member, $paid, 'realizado');
            DB::transaction(function () use ($payment, $by) {
                PaymentTransaction::create([
                    'receipt_number' => ReceiptNumber::next(today()), 'payment_id' => $payment->id, 'amount' => $payment->amount,
                    'method' => 'efectivo', 'date' => today()->toDateString(), 'registered_by' => $by->id,
                ]);
            });
            $this->payment($member, $pending, 'pendiente');
        }
    }

    private function payment(Member $member, Charge $charge, string $status): Payment
    {
        return Payment::create([
            'member_id' => $member->id, 'charge_id' => $charge->id, 'amount' => $charge->amount,
            'payment_method' => 'efectivo', 'date' => today()->toDateString(), 'status' => $status,
        ]);
    }

    private function minute(User $by): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj\n"
            ."3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
        $path = 'minutes/e2e-acta-base.pdf';
        Storage::disk(MemberFiles::DISK)->put($path, $pdf);

        Minute::create([
            'date' => today()->toDateString(), 'type' => 'ordinaria', 'title' => 'Acta E2E base',
            'description' => 'Acta de prueba', 'file_path' => $path, 'file_name' => 'acta-e2e.pdf',
            'file_format' => 'pdf', 'file_size' => strlen($pdf), 'user_id' => $by->id,
        ]);
    }
}
