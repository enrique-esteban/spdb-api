<?php

namespace Database\Factories;

use App\Models\Game;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Game>
 */
class GameFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'igdb_id' => fake()->unique()->numberBetween(1, 500000),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
            'summary' => fake()->paragraph(),
            'cover_image_id' => null,
            'first_release_date' => fake()->date(),
            'rating' => fake()->randomFloat(2, 0, 100),
            'rating_count' => fake()->numberBetween(1, 5000),
        ];
    }
}
