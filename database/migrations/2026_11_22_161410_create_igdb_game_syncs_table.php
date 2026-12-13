<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Historial de ejecuciones de igdb:sync-games, para reanudarlas (--resume)
     * y saber desde cuándo pedir cambios (--changed).
     */
    public function up(): void
    {
        Schema::create('igdb_game_syncs', function (Blueprint $table) {
            $table->id();
            $table->timestamp('updated_since')->nullable();
            $table->unsignedBigInteger('after_igdb_id')->default(0);
            $table->unsignedInteger('saved_count')->default(0);
            $table->boolean('covers_all_changes');
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('igdb_game_syncs');
    }
};
