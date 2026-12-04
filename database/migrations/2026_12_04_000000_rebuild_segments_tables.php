<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recrea las tablas de tramos con su esquema definitivo. Estaban vacías y sin uso; si no lo
     * están, se aborta sin tocar nada (SQLite no permite agregar claves foráneas con ALTER).
     */
    public function up(): void
    {
        foreach (['route_segment', 'waypoints', 'segments'] as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("La tabla «{$table}» tiene datos: respáldalos y vacíala antes de migrar los tramos.");
            }
        }

        $this->drop();

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->foreignId('origin_stop_id')->constrained('stops')->restrictOnDelete();
            $table->foreignId('destination_stop_id')->constrained('stops')->restrictOnDelete();
            $table->decimal('distance_km', 8, 2)->default(0);
            $table->boolean('is_default')->default(false);
            $table->boolean('available')->default(true);
            $table->timestamps();
            $table->index(['origin_stop_id', 'destination_stop_id']);
        });

        // Máximo un tramo predeterminado por par (índice parcial: SQLite y PostgreSQL).
        DB::statement('CREATE UNIQUE INDEX segments_default_pair_unique ON segments (origin_stop_id, destination_stop_id) WHERE is_default');

        Schema::create('waypoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('position');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 10, 8);
            $table->timestamps();
            $table->unique(['segment_id', 'position']);
        });

        Schema::create('route_segment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('segment_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('order');
            $table->boolean('reversed')->default(false);
            $table->timestamps();
            $table->unique(['route_id', 'order']);
        });
    }

    /** Vuelve al esquema anterior (vacío). */
    public function down(): void
    {
        $this->drop();

        Schema::create('segments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('available')->default(true);
            $table->timestamps();
        });
        Schema::create('route_segment', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->onDelete('cascade');
            $table->foreignId('segment_id')->constrained()->onDelete('cascade');
            $table->smallInteger('order');
            $table->timestamps();
        });
        Schema::create('waypoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_id')->constrained()->onDelete('cascade');
            $table->decimal('latitude', 10, 8);
            $table->decimal('longitude', 10, 8);
            $table->timestamps();
        });
    }

    private function drop(): void
    {
        foreach (['route_segment', 'waypoints', 'segments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
