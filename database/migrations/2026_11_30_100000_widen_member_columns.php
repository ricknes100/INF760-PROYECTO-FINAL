<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Alinea el tamaño de las columnas con las validaciones (App\Support\MemberRules).
     * PostgreSQL rechazaría valores que la validación sí permite (SQLite no valida la longitud).
     * Solo se AMPLÍA (nunca se recorta): las claves foráneas members.person_id y members.license_id
     * son varchar sin límite, así que siguen siendo compatibles con las claves ampliadas.
     */
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->string('ci', 20)->change();
            $table->string('name', 30)->change();
            $table->string('first_surname', 30)->change();
            $table->string('second_surname', 30)->change();
            $table->string('phone', 20)->change();
        });

        Schema::table('licenses', function (Blueprint $table) {
            $table->string('license_number', 20)->change();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('plate', 20)->change();
            $table->string('brand', 50)->change();
            $table->string('model', 50)->change();
            $table->string('ruat', 50)->change();
        });
    }

    public function down(): void
    {
        // No se reduce: podría truncar o rechazar datos ya guardados.
    }
};
