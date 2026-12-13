<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relaciones entre juegos (DLC, remake, similares…).
     *
     * El juego relacionado se guarda por su ID de IGDB porque puede no estar
     * todavía en el catálogo: la relación se resuelve sola cuando se importe.
     */
    public function up(): void
    {
        Schema::create('game_relations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('related_igdb_id')->index();
            $table->string('type', 32);

            $table->unique(['game_id', 'type', 'related_igdb_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_relations');
    }
};
