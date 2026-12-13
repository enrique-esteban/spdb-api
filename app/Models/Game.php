<?php

namespace App\Models;

use App\Enums\GameType;
use Database\Factories\GameFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'igdb_id',
    'name',
    'slug',
    'summary',
    'cover_image_id',
    'first_release_date',
    'rating',
    'rating_count',
    'game_type',
    'igdb_updated_at',
])]
class Game extends Model
{
    /** @use HasFactory<GameFactory> */
    use HasFactory;

    private const COVER_URL = 'https://images.igdb.com/igdb/image/upload/t_cover_big/%s.jpg';

    /**
     * Valoraciones de usuarios necesarias para publicar su media, para que dos o tres
     * votos no den una nota poco representativa.
     */
    public const USER_RATING_MIN_VOTES = 5;

    /**
     * @return BelongsToMany<Genre, $this>
     */
    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class);
    }

    /**
     * @return BelongsToMany<Theme, $this>
     */
    public function themes(): BelongsToMany
    {
        return $this->belongsToMany(Theme::class);
    }

    /**
     * @return BelongsToMany<Platform, $this>
     */
    public function platforms(): BelongsToMany
    {
        return $this->belongsToMany(Platform::class);
    }

    /**
     * @return BelongsToMany<GameMode, $this>
     */
    public function gameModes(): BelongsToMany
    {
        return $this->belongsToMany(GameMode::class);
    }

    /**
     * @return BelongsToMany<Franchise, $this>
     */
    public function franchises(): BelongsToMany
    {
        return $this->belongsToMany(Franchise::class);
    }

    /**
     * @return HasMany<GameRelation, $this>
     */
    public function gameRelations(): HasMany
    {
        return $this->hasMany(GameRelation::class);
    }

    /**
     * @return HasMany<Review, $this>
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Si hay suficientes valoraciones de usuarios para mostrar su media.
     */
    public function hasPublicUserRating(): bool
    {
        return $this->user_rating !== null && $this->user_rating_count >= self::USER_RATING_MIN_VOTES;
    }

    /**
     * Recalcula en una sola sentencia la media y el recuento de valoraciones de usuarios,
     * de forma que dos votos simultáneos no se pisen.
     */
    public function refreshUserRating(): void
    {
        $reviews = Review::query()->whereColumn('reviews.game_id', 'games.id');

        static::query()->whereKey($this->getKey())->toBase()->update([
            'user_rating' => (clone $reviews)->selectRaw('round(avg(score), 2)'),
            'user_rating_count' => (clone $reviews)->selectRaw('count(*)'),
        ]);

        $this->refresh();
    }

    /**
     * Número de valoraciones de usuarios por cada nota, de 1 a 10 (incluidas las que no tienen votos).
     *
     * @return list<array{score: int, count: int}>
     */
    public function userRatingDistribution(): array
    {
        $counts = $this->reviews()
            ->toBase()
            ->selectRaw('score, count(*) as total')
            ->groupBy('score')
            ->pluck('total', 'score');

        return collect(range(Review::MIN_SCORE, Review::MAX_SCORE))
            ->map(fn (int $score): array => ['score' => $score, 'count' => (int) ($counts[$score] ?? 0)])
            ->all();
    }

    /**
     * Juegos cuyo nombre contiene el término (sin distinguir mayúsculas).
     *
     * @param  Builder<Game>  $query
     */
    #[Scope]
    protected function nameContains(Builder $query, string $term): void
    {
        $query->whereLike('name', '%'.addcslashes($term, '%_\\').'%', caseSensitive: false);
    }

    /**
     * Juegos asociados a la clasificación (plataforma, género, saga...) con ese slug.
     *
     * @param  Builder<Game>  $query
     */
    #[Scope]
    protected function inClassification(Builder $query, string $relation, string $slug): void
    {
        $query->whereHas($relation, fn (Builder $classification) => $classification->where('slug', $slug));
    }

    /**
     * Juegos lanzados entre dos años (ambos opcionales e inclusivos).
     *
     * @param  Builder<Game>  $query
     */
    #[Scope]
    protected function releasedBetween(Builder $query, ?int $fromYear, ?int $toYear): void
    {
        $query
            ->when($fromYear, fn (Builder $q) => $q->whereDate('first_release_date', '>=', "{$fromYear}-01-01"))
            ->when($toYear, fn (Builder $q) => $q->whereDate('first_release_date', '<=', "{$toYear}-12-31"));
    }

    /**
     * Ordena dejando siempre los valores nulos al final y desempata por id para paginar de forma estable.
     *
     * @param  Builder<Game>  $query
     * @param  'asc'|'desc'  $direction
     */
    #[Scope]
    protected function sortedBy(Builder $query, string $column, string $direction): void
    {
        $query->orderByRaw(sprintf('%s %s nulls last', $query->getGrammar()->wrap($column), $direction))
            ->orderBy('id');
    }

    /**
     * URL de la portada en el CDN de IGDB, construida a partir de su image_id.
     *
     * @return Attribute<?string, never>
     */
    protected function coverUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->cover_image_id === null
            ? null
            : sprintf(self::COVER_URL, $this->cover_image_id));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'igdb_id' => 'integer',
            'first_release_date' => 'date',
            'rating' => 'decimal:2',
            'rating_count' => 'integer',
            'user_rating' => 'decimal:2',
            'user_rating_count' => 'integer',
            'game_type' => GameType::class,
            'igdb_updated_at' => 'datetime',
        ];
    }
}
