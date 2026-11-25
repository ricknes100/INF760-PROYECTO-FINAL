<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Un usuario inactivo no puede iniciar sesión (se desactiva en lugar de eliminarlo).
            $table->boolean('active')->default(true)->after('password');
            // Contraseña temporal (alta o restablecimiento por el admin): debe cambiarla al ingresar.
            $table->boolean('must_change_password')->default(false)->after('active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['active', 'must_change_password', 'last_login_at']);
        });
    }
};
