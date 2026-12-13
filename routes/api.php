<?php

use App\Http\Controllers\Api\AuthenticatedSessionController;
use App\Http\Controllers\Api\GameController;
use App\Http\Controllers\Api\GameSearchController;
use App\Http\Controllers\Api\RegisteredUserController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\TaxonomyController;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/register', [RegisteredUserController::class, 'store'])
    ->middleware('throttle:register')
    ->name('auth.register');

Route::post('/login', [AuthenticatedSessionController::class, 'store'])
    ->middleware('throttle:login')
    ->name('auth.login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('auth.logout');

    Route::get('/user', fn (Request $request): UserResource => new UserResource($request->user()))
        ->name('auth.user');
});

Route::get('/games/search', GameSearchController::class)
    ->middleware('throttle:igdb-search')
    ->name('games.search');

Route::apiResource('games', GameController::class)
    ->only(['index', 'show'])
    ->scoped(['game' => 'slug']);

Route::get('/games/{game:slug}/reviews', [ReviewController::class, 'index'])
    ->name('games.reviews.index');

Route::middleware('auth:sanctum')
    ->controller(ReviewController::class)
    ->prefix('/games/{game:slug}/review')
    ->name('games.review.')
    ->group(function (): void {
        Route::get('/', 'show')->name('show');
        Route::put('/', 'upsert')->name('upsert');
        Route::delete('/', 'destroy')->name('destroy');
    });

Route::controller(TaxonomyController::class)
    ->whereIn('taxonomy', array_keys(TaxonomyController::TAXONOMIES))
    ->name('taxonomies.')
    ->group(function (): void {
        Route::get('/{taxonomy}', 'index')->name('index');
        Route::get('/{taxonomy}/{slug}', 'show')->name('show');
    });
