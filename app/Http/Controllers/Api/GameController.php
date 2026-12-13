<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\GameIndexRequest;
use App\Http\Resources\GameDetailResource;
use App\Http\Resources\GameResource;
use App\Models\Game;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GameController extends Controller
{
    /**
     * Filtros del listado y la relación de Game sobre la que se aplica cada uno.
     *
     * @var array<string, string>
     */
    private const CLASSIFICATION_FILTERS = [
        'platform' => 'platforms',
        'genre' => 'genres',
        'franchise' => 'franchises',
        'theme' => 'themes',
        'mode' => 'gameModes',
    ];

    /**
     * Listado paginado del catálogo con búsqueda, filtros y ordenación.
     */
    public function index(GameIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $sorting = $request->sorting();

        $query = Game::query()
            ->with(['platforms', 'genres'])
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->nameContains($term))
            ->when(isset($filters['type']), fn ($q) => $q->where('game_type', $filters['type']))
            ->when($filters['min_votes'] ?? null, fn ($q, int $minVotes) => $q->where('rating_count', '>=', $minVotes))
            ->releasedBetween($filters['year_from'] ?? null, $filters['year_to'] ?? null)
            ->sortedBy($sorting['column'], $sorting['direction']);

        foreach (self::CLASSIFICATION_FILTERS as $filter => $relation) {
            $query->when($filters[$filter] ?? null, fn ($q, string $slug) => $q->inClassification($relation, $slug));
        }

        return GameResource::collection(
            $query->paginate($filters['per_page'] ?? 24)->withQueryString()
        );
    }

    /**
     * Ficha completa de un juego.
     */
    public function show(Game $game): GameDetailResource
    {
        $game->load([
            'platforms',
            'genres',
            'themes',
            'gameModes',
            'franchises',
            'gameRelations.relatedGame',
        ]);

        return new GameDetailResource($game);
    }
}
