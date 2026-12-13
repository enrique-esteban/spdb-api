<?php

namespace App\Http\Resources;

use App\Models\Game;
use App\Models\GameRelation;
use Illuminate\Http\Request;

/**
 * Ficha completa de un juego, con todas sus clasificaciones y juegos relacionados.
 *
 * @mixin Game
 */
class GameDetailResource extends GameResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'summary' => $this->summary,
            'user_rating_min_votes' => Game::USER_RATING_MIN_VOTES,
            'user_rating_distribution' => $this->hasPublicUserRating() ? $this->userRatingDistribution() : null,
            'themes' => TaxonomyResource::collection($this->whenLoaded('themes')),
            'game_modes' => TaxonomyResource::collection($this->whenLoaded('gameModes')),
            'franchises' => TaxonomyResource::collection($this->whenLoaded('franchises')),
            'related' => $this->whenLoaded('gameRelations', fn (): array => $this->gameRelations
                ->filter(fn (GameRelation $relation): bool => $relation->relatedGame !== null)
                ->map(fn (GameRelation $relation): array => [
                    'type' => $relation->type->value,
                    'game' => new GameResource($relation->relatedGame),
                ])
                ->values()
                ->all()),
        ];
    }
}
