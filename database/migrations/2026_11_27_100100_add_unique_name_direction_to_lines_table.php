<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Una línea tiene como máximo una fila por sentido (ida y vuelta, unidas por el nombre). */
    public function up(): void
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->unique(['name', 'direction']);
        });
    }

    public function down(): void
    {
        Schema::table('lines', function (Blueprint $table) {
            $table->dropUnique(['name', 'direction']);
        });
    }
};
