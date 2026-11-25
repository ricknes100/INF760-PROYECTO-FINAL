<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Trazo dibujado en el mapa: lista ordenada de puntos [{lat, lng}, ...]. */
    public function up(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->json('path')->nullable()->after('distance_km');
        });
    }

    public function down(): void
    {
        Schema::table('routes', function (Blueprint $table) {
            $table->dropColumn('path');
        });
    }
};
