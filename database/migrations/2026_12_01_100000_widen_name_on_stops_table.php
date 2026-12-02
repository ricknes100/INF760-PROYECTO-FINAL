<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Amplía el nombre de la parada de 20 a 60 caracteres; el índice único se conserva. */
    public function up(): void
    {
        Schema::table('stops', function (Blueprint $table) {
            $table->string('name', 60)->change();
        });
    }

    public function down(): void
    {
        // No se puede reducir si ya hay nombres más largos (se perderían datos).
        if (DB::table('stops')->whereRaw('LENGTH(name) > 20')->exists()) {
            return;
        }

        Schema::table('stops', function (Blueprint $table) {
            $table->string('name', 20)->change();
        });
    }
};
