<?php

namespace App\Http\Resources;

use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Representación resumida de un juego, pensada para tarjetas y listados.
 *
 * @mixin Game
 */
class GameResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'cover_image_id' => $this->cover_image_id,
            'cover_url' => $this->cover_url,
            'rating' => $this->rating === null ? null : (float) $this->rating,
            'rating_count' => $this->rating_count,
            'user_rating' => $this->hasPublicUserRating() ? (float) $this->user_rating : null,
            'user_rating_count' => $this->user_rating_count,
            'first_release_date' => $this->first_release_date?->toDateString(),
            'game_type' => $this->game_type?->value,
            'platforms' => TaxonomyResource::collection($this->whenLoaded('platforms')),
            'genres' => TaxonomyResource::collection($this->whenLoaded('genres')),
        ];
    }
}
