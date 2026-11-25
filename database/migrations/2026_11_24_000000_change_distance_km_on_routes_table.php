<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** La distancia calculada del mapa necesita decimales (antes smallint). */
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->decimal('distance_km', 8, 2)->default(0)->change();
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->smallInteger('distance_km')->default(0)->change();
        });
    }
};
