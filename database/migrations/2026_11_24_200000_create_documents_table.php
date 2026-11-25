<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('member_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['carnet', 'licencia', 'otro']);
            $table->string('name');                       // nombre original, solo para mostrar
            $table->string('path');                       // ruta en el disco privado (nombre aleatorio)
            $table->enum('format', ['jpg', 'png', 'pdf']);
            $table->unsignedInteger('size');              // bytes
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
