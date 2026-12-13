<?php

namespace Database\Factories;

use App\Enums\GameRelationType;
use App\Models\Game;
use App\Models\GameRelation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GameRelation>
 */
class GameRelationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'game_id' => Game::factory(),
            'related_igdb_id' => fake()->unique()->numberBetween(1, 500000),
            'type' => fake()->randomElement(GameRelationType::cases()),
        ];
    }
}
