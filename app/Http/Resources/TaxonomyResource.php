<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Clasificación de juegos: plataforma, género, tema, modo de juego o saga.
 */
class TaxonomyResource extends JsonResource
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
            'abbreviation' => $this->whenHas('abbreviation'),
            'games_count' => $this->whenCounted('games'),
        ];
    }
}
