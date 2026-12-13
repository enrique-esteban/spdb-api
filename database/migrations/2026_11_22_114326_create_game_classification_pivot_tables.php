<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabla pivote => [tabla relacionada, columna de la clave foránea].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const PIVOTS = [
        'game_genre' => ['genres', 'genre_id'],
        'game_theme' => ['themes', 'theme_id'],
        'game_platform' => ['platforms', 'platform_id'],
        'game_game_mode' => ['game_modes', 'game_mode_id'],
        'franchise_game' => ['franchises', 'franchise_id'],
    ];

    public function up(): void
    {
        foreach (self::PIVOTS as $pivot => [$relatedTable, $foreignKey]) {
            Schema::create($pivot, function (Blueprint $table) use ($relatedTable, $foreignKey) {
                $table->foreignId('game_id')->constrained()->cascadeOnDelete();
                $table->foreignId($foreignKey)->constrained($relatedTable)->cascadeOnDelete();

                $table->primary(['game_id', $foreignKey]);
                // Para filtrar juegos por género, plataforma, etc.
                $table->index($foreignKey);
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::PIVOTS) as $pivot) {
            Schema::dropIfExists($pivot);
        }
    }
};
