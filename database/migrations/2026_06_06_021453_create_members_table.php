<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('members', function (Blueprint $table) {
            $table->id();
            $table->string('person_id');
            $table->foreign('person_id')->references('ci')->on('people')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('license_id');
            $table->foreign('license_id')->references('license_number')->on('licenses')->onDelete('cascade');
            $table->date('birth_date');
            $table->date('affiliation_date');
            $table->enum('status', ['activo', 'inactivo', 'suspendido'])->default('inactivo');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('members');
    }
};
