<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro de cada ejecución del generador (quién y cuándo).
        Schema::create('assignment_generations', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            // null cuando lo ejecuta el scheduler/comando sin usuario.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('type', ['automatica', 'regeneracion'])->default('automatica');
            $table->unsignedInteger('assigned_count')->default(0);
            $table->timestamps();
        });

        Schema::table('line_member', function (Blueprint $table) {
            $table->foreignId('generation_id')->nullable()
                ->constrained('assignment_generations')->nullOnDelete();
            $table->index(['date', 'status']);
            $table->index(['member_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::table('line_member', function (Blueprint $table) {
            $table->dropForeign(['generation_id']);
            $table->dropColumn('generation_id');
            $table->dropIndex(['date', 'status']);
            $table->dropIndex(['member_id', 'date']);
        });
        Schema::dropIfExists('assignment_generations');
    }
};
