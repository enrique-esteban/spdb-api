<?php

namespace App\Services\Igdb;

use App\Models\Game;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Busca juegos en IGDB para el panel y los importa uno a uno al catálogo local.
 */
class IgdbGameImporter
{
    private const SEARCH_LIMIT = 15;

    private const LABEL_CACHE_TTL_SECONDS = 3600;

    public function __construct(
        private readonly IgdbClient $client,
        private readonly IgdbGameSynchronizer $synchronizer,
    ) {}

    /**
     * Busca juegos por nombre y devuelve opciones listas para un selector.
     *
     * @return array<int, string> ID de IGDB => "Nombre (año)"
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function search(string $term): array
    {
        $term = trim($term);

        if ($term === '') {
            return [];
        }

        $results = $this->client->query('games', sprintf(
            'search "%s"; fields name, first_release_date; where version_parent = null; limit %d;',
            $this->escape($term),
            self::SEARCH_LIMIT,
        ));

        $options = collect($results)
            ->mapWithKeys(fn (array $game): array => [$game['id'] => $this->formatOptionLabel($game)])
            ->all();

        // Al elegir un resultado, Filament pide su etiqueta: así no hace falta volver a llamar a IGDB.
        foreach ($options as $igdbId => $label) {
            Cache::put($this->labelCacheKey($igdbId), $label, self::LABEL_CACHE_TTL_SECONDS);
        }

        return $options;
    }

    /**
     * Devuelve la etiqueta "Nombre (año)" de un juego, o null si IGDB no lo conoce.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function optionLabel(int $igdbId): ?string
    {
        if ($label = Cache::get($this->labelCacheKey($igdbId))) {
            return $label;
        }

        $results = $this->client->query('games', sprintf(
            'fields name, first_release_date; where id = %d;',
            $igdbId,
        ));

        if ($results === []) {
            return null;
        }

        $label = $this->formatOptionLabel($results[0]);
        Cache::put($this->labelCacheKey($igdbId), $label, self::LABEL_CACHE_TTL_SECONDS);

        return $label;
    }

    /**
     * Descarga un juego de IGDB y lo crea, o lo actualiza si ya se importó antes,
     * junto con sus clasificaciones y relaciones.
     *
     * @throws IgdbGameNotFoundException
     * @throws ConnectionException
     * @throws RequestException
     */
    public function import(int $igdbId): Game
    {
        $existed = Game::where('igdb_id', $igdbId)->exists();

        $game = $this->synchronizer->syncOne($igdbId) ?? throw IgdbGameNotFoundException::forId($igdbId);
        $game->wasRecentlyCreated = ! $existed;

        return $game;
    }

    /**
     * @param  array{name: string, first_release_date?: int}  $game
     */
    private function formatOptionLabel(array $game): string
    {
        if (! isset($game['first_release_date'])) {
            return $game['name'];
        }

        return sprintf('%s (%d)', $game['name'], Carbon::createFromTimestampUTC($game['first_release_date'])->year);
    }

    private function labelCacheKey(int $igdbId): string
    {
        return "igdb.game-label.{$igdbId}";
    }

    /**
     * Escapa el texto para usarlo dentro de una cadena de Apicalypse.
     */
    private function escape(string $term): string
    {
        return str_replace(['\\', '"'], ['\\\\', '\\"'], $term);
    }
}
