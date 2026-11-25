<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** El formulario permite registrar un afiliado sin licencia: license_id debe admitir NULL. */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('license_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // No se vuelve a NOT NULL: fallaría si ya existen afiliados sin licencia.
    }
};
