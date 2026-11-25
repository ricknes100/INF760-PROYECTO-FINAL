<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Un afiliado no puede tener dos asignaciones APROBADAS el mismo día.
     * Índice único parcial (SQLite y PostgreSQL); las canceladas/pendientes no cuentan.
     */
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX line_member_member_date_approved_unique ON line_member (member_id, date) WHERE status = 'aprobado'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS line_member_member_date_approved_unique');
    }
};
