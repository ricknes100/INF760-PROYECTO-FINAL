<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minutes', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->enum('type', ['ordinaria', 'extraordinaria', 'directiva']);
            $table->string('title', 150);
            $table->text('description')->nullable();
            // El archivo vive en el disco PRIVADO; solo se guarda la ruta (nunca viaja al navegador).
            $table->string('file_path');
            $table->string('file_name');                       // nombre original, solo para mostrar
            $table->enum('file_format', ['pdf', 'jpg', 'png']);
            $table->unsignedInteger('file_size');              // bytes
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // quién la registró
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minutes');
    }
};
