<?php

namespace Database\Factories;

use App\Models\Game;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'game_id' => Game::factory(),
            'score' => fake()->numberBetween(Review::MIN_SCORE, Review::MAX_SCORE),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraphs(2, true),
        ];
    }

    /**
     * Solo nota, sin reseña escrita.
     */
    public function scoreOnly(): static
    {
        return $this->state(fn (array $attributes) => [
            'title' => null,
            'body' => null,
        ]);
    }
}
