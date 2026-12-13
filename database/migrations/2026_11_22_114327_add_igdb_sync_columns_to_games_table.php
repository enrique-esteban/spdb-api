<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COVER_URL = 'https://images.igdb.com/igdb/image/upload/t_cover_big/%s.jpg';

    /**
     * Sustituye la URL fija de la portada por su image_id de IGDB (así se puede
     * pedir cualquier tamaño) y añade los datos necesarios para la sincronización.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('cover_image_id')->nullable();
            $table->unsignedTinyInteger('game_type')->nullable()->index();
            $table->timestamp('igdb_updated_at')->nullable();
        });

        DB::table('games')->whereNotNull('cover_url')->orderBy('id')->each(function (object $game): void {
            if (preg_match('#/upload/[^/]+/([^/.]+)\.\w+$#', $game->cover_url, $matches)) {
                DB::table('games')->where('id', $game->id)->update(['cover_image_id' => $matches[1]]);
            }
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('cover_url');
        });
    }

    /**
     * Las portadas añadidas a mano con una URL ajena a IGDB no se pueden recuperar.
     */
    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->string('cover_url')->nullable();
        });

        DB::table('games')->whereNotNull('cover_image_id')->orderBy('id')->each(function (object $game): void {
            DB::table('games')->where('id', $game->id)->update([
                'cover_url' => sprintf(self::COVER_URL, $game->cover_image_id),
            ]);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['cover_image_id', 'game_type', 'igdb_updated_at']);
        });
    }
};
