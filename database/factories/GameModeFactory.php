<?php

namespace Database\Factories;

use App\Models\GameMode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<GameMode>
 */
class GameModeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->words(2, true);

        return [
            'igdb_id' => fake()->unique()->numberBetween(1, 500000),
            'name' => Str::title($name),
            'slug' => Str::slug($name),
        ];
    }
}
