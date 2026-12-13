<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Media (1–10) y número de valoraciones de los usuarios, precalculadas a partir
     * de "reviews" para poder ordenar y filtrar el catálogo sin agregar en cada consulta.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->decimal('user_rating', 4, 2)->nullable();
            $table->unsignedInteger('user_rating_count')->default(0)->index();
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn(['user_rating', 'user_rating_count']);
        });
    }
};
