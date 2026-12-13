<?php

namespace Database\Factories;

use App\Models\IgdbGameSync;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IgdbGameSync>
 */
class IgdbGameSyncFactory extends Factory
{
    /**
     * Una sincronización completa terminada.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = fake()->dateTimeBetween('-1 month', '-1 day');

        return [
            'updated_since' => null,
            'after_igdb_id' => fake()->numberBetween(1, 500000),
            'saved_count' => fake()->numberBetween(1, 500000),
            'covers_all_changes' => true,
            'started_at' => $startedAt,
            'completed_at' => (clone $startedAt)->modify('+30 minutes'),
        ];
    }

    /**
     * Lanzada con --since: no sirve como punto de partida de --changed.
     */
    public function since(string $date): static
    {
        return $this->state(fn (): array => [
            'updated_since' => $date,
            'covers_all_changes' => false,
        ]);
    }

    /**
     * Cortada a medias, pendiente de --resume.
     */
    public function interrupted(int $afterIgdbId): static
    {
        return $this->state(fn (): array => [
            'after_igdb_id' => $afterIgdbId,
            'completed_at' => null,
        ]);
    }
}
