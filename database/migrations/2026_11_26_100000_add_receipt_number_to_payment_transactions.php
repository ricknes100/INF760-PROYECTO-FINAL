<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Contador de recibos: una sola fila, se bloquea al numerar.
        Schema::create('receipt_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('receipt_number', 20)->nullable()->after('id');
        });

        // Movimientos existentes: en orden de id, con el año de su fecha y correlativo continuo.
        $last = 0;
        foreach (DB::table('payment_transactions')->orderBy('id')->get(['id', 'date']) as $row) {
            $last++;
            DB::table('payment_transactions')->where('id', $row->id)->update([
                'receipt_number' => sprintf('REC-%s-%06d', substr((string) $row->date, 0, 4), $last),
            ]);
        }

        DB::table('receipt_counters')->insert(['id' => 1, 'last_number' => $last, 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('receipt_number', 20)->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->dropUnique(['receipt_number']);
            $table->dropColumn('receipt_number');
        });

        Schema::dropIfExists('receipt_counters');
    }
};
