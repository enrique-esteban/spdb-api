<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TaxonomyResource;
use App\Models\Franchise;
use App\Models\GameMode;
use App\Models\Genre;
use App\Models\Platform;
use App\Models\Theme;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Listado y detalle de las clasificaciones del catálogo (plataformas, géneros, sagas...).
 */
class TaxonomyController extends Controller
{
    /**
     * Segmento de URL de cada clasificación y su modelo.
     *
     * @var array<string, class-string<Model>>
     */
    public const TAXONOMIES = [
        'platforms' => Platform::class,
        'genres' => Genre::class,
        'franchises' => Franchise::class,
        'themes' => Theme::class,
        'game-modes' => GameMode::class,
    ];

    /**
     * Clasificaciones ordenadas por número de juegos, con búsqueda opcional por nombre.
     */
    public function index(Request $request, string $taxonomy): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $items = $this->query($taxonomy)
            ->withCount('games')
            ->when($validated['q'] ?? null, fn (Builder $q, string $term) => $q->whereLike('name', '%'.addcslashes($term, '%_\\').'%'))
            ->orderByDesc('games_count')
            ->orderBy('name')
            ->paginate($validated['per_page'] ?? 50)
            ->withQueryString();

        return TaxonomyResource::collection($items);
    }

    /**
     * Detalle de una clasificación por su slug.
     */
    public function show(string $taxonomy, string $slug): TaxonomyResource
    {
        $item = $this->query($taxonomy)
            ->withCount('games')
            ->where('slug', $slug)
            ->firstOrFail();

        return new TaxonomyResource($item);
    }

    /**
     * @return Builder<Model>
     */
    private function query(string $taxonomy): Builder
    {
        return self::TAXONOMIES[$taxonomy]::query();
    }
}
