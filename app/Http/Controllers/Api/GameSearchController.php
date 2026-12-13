<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Igdb\IgdbClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GameSearchController extends Controller
{
    public function __invoke(Request $request, IgdbClient $igdb): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        // Escapamos comillas para no romper la consulta Apicalypse.
        $term = addcslashes($validated['q'], '"\\');
        $limit = $validated['limit'] ?? 10;

        $games = $igdb->query('games', <<<APICALYPSE
            search "{$term}";
            fields name, slug, summary, first_release_date, total_rating,
                   cover.image_id, platforms.name, genres.name;
            limit {$limit};
            APICALYPSE);

        return response()->json(['data' => $games]);
    }
}
