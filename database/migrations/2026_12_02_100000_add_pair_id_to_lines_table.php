<?php

use App\Support\LinePairing;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada línea son dos filas (ida y vuelta) enlazadas de forma cruzada con pair_id.
     * El índice único garantiza que dos filas no apunten a la misma pareja.
     * unique(name, direction) se conserva.
     */
    public function up(): void
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->unsignedBigInteger('pair_id')->nullable()->after('direction');
            $table->foreign('pair_id')->references('id')->on('lines')->restrictOnDelete();
            $table->unique('pair_id');
        });

        // Relleno seguro: solo los nombres con exactamente una ida y una vuelta. El resto
        // se reporta con `php artisan lines:pair` (nunca se inventan datos aquí).
        LinePairing::backfill();
    }

    public function down(): void
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->dropForeign(['pair_id']);
            $table->dropUnique(['pair_id']);
            $table->dropColumn('pair_id');
        });
    }
};
