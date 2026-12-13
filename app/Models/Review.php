<?php

namespace App\Models;

use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valoración de un usuario sobre un juego: nota del 1 al 10 y, opcionalmente, reseña escrita.
 */
#[Fillable([
    'score',
    'title',
    'body',
])]
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    public const MIN_SCORE = 1;

    public const MAX_SCORE = 10;

    /**
     * Mantiene al día la media y el recuento precalculados del juego.
     */
    protected static function booted(): void
    {
        static::saved(fn (Review $review) => $review->game->refreshUserRating());
        static::deleted(fn (Review $review) => $review->game->refreshUserRating());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * Valoraciones que incluyen reseña escrita (no solo nota).
     *
     * @param  Builder<Review>  $query
     */
    #[Scope]
    protected function withText(Builder $query): void
    {
        $query->whereNotNull('body');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'score' => 'integer',
        ];
    }
}
