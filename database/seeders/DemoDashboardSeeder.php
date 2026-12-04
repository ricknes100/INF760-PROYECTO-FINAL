<?php

namespace Database\Seeders;

use App\Models\Charge;
use App\Models\Line;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentTransaction;
use App\Support\ReceiptNumber;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Datos de demostración para los gráficos del dashboard. SOLO entorno local; no está en DatabaseSeeder.
 *
 *   php artisan db:seed --class=DemoDashboardSeeder
 *
 * Idempotente: borra y recrea ÚNICAMENTE lo marcado como demo:
 *  - pagos (y sus movimientos) con observation = MARK
 *  - asignaciones cuya generación tiene created_at = SENTINEL
 * Nunca pisa un día que ya tenga asignaciones reales.
 */
class DemoDashboardSeeder extends Seeder
{
    public const MARK = '[DEMO-DASHBOARD]';

    public const SENTINEL = '2000-01-01 00:00:00';

    /** concepto => [monto, de cada 10 pagos cuántos están pagados] */
    private const CHARGES = [
        'Demo: cuota mensual' => [60, 9],
        'Demo: cuota extraordinaria' => [100, 6],
        'Demo: carnet' => [30, 4],
        'Demo: multa' => [50, 2],
    ];

    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->error('DemoDashboardSeeder solo puede ejecutarse en el entorno "local" (actual: '.app()->environment().').');

            return;
        }

        $members = Member::orderBy('id')->limit(30)->pluck('id')->all();
        if ($members === []) {
            $this->command?->warn('No hay afiliados. Ejecuta primero: php artisan db:seed --class=TestDataSeeder');

            return;
        }

        DB::transaction(function () use ($members) {
            $this->clean();
            $this->payments($members);
            $this->assignments($members);
        });

        $this->command?->info('Datos de demostración del dashboard listos.');
    }

    private function clean(): void
    {
        $payments = DB::table('payments')->where('observation', self::MARK)->pluck('id');
        // Con consultas directas: el modelo impide borrar movimientos (son registros contables).
        DB::table('payment_transactions')->whereIn('payment_id', $payments)->delete();
        DB::table('payments')->whereIn('id', $payments)->delete();

        $generations = DB::table('assignment_generations')->where('created_at', self::SENTINEL)->pluck('id');
        DB::table('line_member')->whereIn('generation_id', $generations)->delete();
        DB::table('assignment_generations')->whereIn('id', $generations)->delete();
    }

    /** @param int[] $members */
    private function payments(array $members): void
    {
        $n = 0;
        foreach (self::CHARGES as $name => [$amount, $paidOfTen]) {
            $charge = Charge::firstOrCreate(['name' => $name], ['description' => self::MARK, 'amount' => $amount]);

            for ($monthsAgo = 11; $monthsAgo >= 0; $monthsAgo--) {
                for ($i = 0; $i < 3 + ($monthsAgo * 5 + $amount) % 6; $i++, $n++) {
                    $month = today()->startOfMonth()->subMonthsNoOverflow($monthsAgo);
                    $date = $month->copy()->day(1 + ($n * 7) % 28)->min(today())->toDateString();
                    $paid = ($n % 10) < $paidOfTen;
                    $method = $n % 3 === 0 ? 'transferencia' : 'efectivo';

                    $payment = Payment::create([
                        'member_id' => $members[$n % count($members)], 'charge_id' => $charge->id, 'amount' => $amount,
                        'payment_method' => $method, 'date' => $date, 'observation' => self::MARK,
                        'status' => $paid ? 'realizado' : 'pendiente',
                    ]);

                    if ($paid) {
                        PaymentTransaction::create([
                            'receipt_number' => ReceiptNumber::next($date), 'payment_id' => $payment->id,
                            'amount' => $amount, 'method' => $method, 'date' => $date, 'observation' => self::MARK,
                            'reference' => $method === 'transferencia' ? "DEMO-$n" : null,
                        ]);
                    }
                }
            }
        }
    }

    /** @param int[] $members Últimos 30 días, repartidos entre las líneas existentes. */
    private function assignments(array $members): void
    {
        $lines = Line::representatives()->orderBy('id')->pluck('id')->all();
        if ($lines === []) {
            return;
        }

        for ($ago = 29; $ago >= 0; $ago--) {
            $date = today()->subDays($ago)->toDateString();
            if (DB::table('line_member')->where('date', $date)->where('status', 'aprobado')->exists()) {
                continue;
            }

            $count = max(1, count($members) - ($ago * 3) % 7);
            $generation = DB::table('assignment_generations')->insertGetId([
                'date' => $date, 'type' => 'automatica', 'assigned_count' => $count,
                'created_at' => self::SENTINEL, 'updated_at' => self::SENTINEL,
            ]);

            DB::table('line_member')->insert(array_map(fn (int $i) => [
                'line_id' => $lines[($i + $ago + $i % 3) % count($lines)], 'member_id' => $members[$i], 'date' => $date,
                'status' => 'aprobado', 'generation_id' => $generation, 'created_at' => now(), 'updated_at' => now(),
            ], range(0, min($count, count($members)) - 1)));
        }
    }
}
