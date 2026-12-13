<?php

namespace Database\Seeders;

use App\Models\Game;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Datos de prueba de valoraciones: jugadores ficticios que puntúan los juegos más votados
 * de IGDB con notas cercanas a su nota en IGDB. Algunos se quedan por debajo del mínimo de
 * votos para poder ver también el estado "Aún sin nota".
 *
 * Se ejecuta a mano: `sail artisan db:seed --class=ReviewSeeder`. Es idempotente.
 */
class ReviewSeeder extends Seeder
{
    private const DEMO_USERS = 40;

    private const GAMES_WITH_RATING = 12;

    private const GAMES_BELOW_MINIMUM = 4;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = $this->demoUsers();

        $games = Game::query()
            ->whereNotNull('rating')
            ->orderByDesc('rating_count')
            ->limit(self::GAMES_WITH_RATING + self::GAMES_BELOW_MINIMUM)
            ->get();

        foreach ($games as $index => $game) {
            $voteCount = $index < self::GAMES_WITH_RATING
                ? fake()->numberBetween(Game::USER_RATING_MIN_VOTES + 3, self::DEMO_USERS)
                : fake()->numberBetween(1, Game::USER_RATING_MIN_VOTES - 1);

            foreach ($users->shuffle()->take($voteCount) as $user) {
                $this->rate($game, $user);
            }
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function demoUsers(): Collection
    {
        return collect(range(1, self::DEMO_USERS))->map(fn (int $number): User => User::firstOrCreate(
            ['email' => "jugador{$number}@example.com"],
            ['name' => fake()->unique()->userName(), 'password' => 'password', 'email_verified_at' => now()],
        ));
    }

    /**
     * Nota alrededor de la de IGDB (±2) y, en un tercio de los casos, reseña escrita.
     */
    private function rate(Game $game, User $user): void
    {
        $center = (float) $game->rating / 10;
        $score = (int) round($center + fake()->randomFloat(1, -2, 2));
        $score = max(Review::MIN_SCORE, min(Review::MAX_SCORE, $score));
        $hasText = fake()->boolean(35);

        $review = $game->reviews()->whereBelongsTo($user)->first()
            ?? $game->reviews()->make()->user()->associate($user);

        $review->fill([
            'score' => $score,
            'title' => $hasText ? rtrim(fake()->sentence(fake()->numberBetween(3, 7)), '.') : null,
            'body' => $hasText ? fake()->paragraphs(fake()->numberBetween(1, 3), true) : null,
        ])->save();

        $review->forceFill(['created_at' => fake()->dateTimeBetween('-1 year')])->saveQuietly();
    }
}
