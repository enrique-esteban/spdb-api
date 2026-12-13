<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReviewRequest;
use App\Http\Resources\ReviewResource;
use App\Models\Game;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ReviewController extends Controller
{
    /**
     * Reseñas escritas de un juego, de la más reciente a la más antigua.
     */
    public function index(Request $request, Game $game): AnonymousResourceCollection
    {
        $perPage = $request->integer('per_page', 10);

        return ReviewResource::collection(
            $game->reviews()
                ->withText()
                ->with('user')
                ->latest()
                ->orderByDesc('id')
                ->paginate(min(max($perPage, 1), 50))
                ->withQueryString()
        );
    }

    /**
     * Valoración del usuario autenticado para el juego.
     */
    public function show(Request $request, Game $game): ReviewResource
    {
        $review = $game->reviews()->whereBelongsTo($request->user())->with('user')->firstOrFail();

        return new ReviewResource($review);
    }

    /**
     * Crea o reemplaza la valoración del usuario autenticado (una por juego).
     */
    public function upsert(ReviewRequest $request, Game $game): ReviewResource
    {
        $user = $request->user();

        $review = $game->reviews()->whereBelongsTo($user)->first()
            ?? $game->reviews()->make()->user()->associate($user);

        $review->fill([
            'title' => null,
            'body' => null,
            ...$request->validated(),
        ])->save();

        return new ReviewResource($review->load('user'));
    }

    /**
     * Elimina la valoración del usuario autenticado.
     */
    public function destroy(Request $request, Game $game): Response
    {
        $game->reviews()->whereBelongsTo($request->user())->firstOrFail()->delete();

        return response()->noContent();
    }
}
