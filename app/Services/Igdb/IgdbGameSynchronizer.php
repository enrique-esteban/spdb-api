<?php

namespace App\Services\Igdb;

use App\Enums\GameRelationType;
use App\Enums\GameType;
use App\Models\Game;
use App\Models\GameRelation;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;

/**
 * Descarga juegos de IGDB y los guarda en el catálogo local junto con sus
 * clasificaciones (géneros, plataformas…) y sus relaciones con otros juegos.
 *
 * Las clasificaciones deben estar sincronizadas antes (igdb:sync-reference):
 * las que aún no existan en local se ignoran.
 */
class IgdbGameSynchronizer
{
    /** Máximo de resultados que IGDB devuelve por petición. */
    public const PAGE_SIZE = 500;

    /** IGDB admite 4 peticiones por segundo. */
    private const DELAY_BETWEEN_REQUESTS_MS = 250;

    private const FIELDS = 'name, slug, summary, cover.image_id, first_release_date, total_rating, total_rating_count, game_type, updated_at, '
        .'genres, themes, platforms, game_modes, franchise, franchises, '
        .'parent_game, dlcs, expansions, standalone_expansions, remakes, remasters, ports, similar_games';

    /**
     * Relación BelongsToMany de Game => campos de IGDB con los IDs relacionados.
     *
     * @var array<string, list<string>>
     */
    private const CLASSIFICATIONS = [
        'genres' => ['genres'],
        'themes' => ['themes'],
        'platforms' => ['platforms'],
        'gameModes' => ['game_modes'],
        'franchises' => ['franchise', 'franchises'],
    ];

    /**
     * Campo de IGDB => tipo de relación entre juegos.
     *
     * @var array<string, GameRelationType>
     */
    private const RELATIONS = [
        'parent_game' => GameRelationType::Parent,
        'dlcs' => GameRelationType::Dlc,
        'expansions' => GameRelationType::Expansion,
        'standalone_expansions' => GameRelationType::StandaloneExpansion,
        'remakes' => GameRelationType::Remake,
        'remasters' => GameRelationType::Remaster,
        'ports' => GameRelationType::Port,
        'similar_games' => GameRelationType::Similar,
    ];

    public function __construct(private readonly IgdbClient $client) {}

    /**
     * Cuántos juegos sincronizaría sync() con los mismos filtros.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function count(?CarbonInterface $updatedSince = null, int $afterId = 0): int
    {
        $result = $this->client->query('games/count', sprintf('where %s;', $this->filter($updatedSince, $afterId)));

        return (int) $result['count'];
    }

    /**
     * Sincroniza, página a página y en orden de ID, todos los juegos que no son
     * ediciones de otro (p. ej. "GOTY Edition").
     *
     * Pagina por cursor de ID ("where id > último") en lugar de por offset,
     * así una sincronización interrumpida se puede reanudar desde $afterId.
     *
     * @param  CarbonInterface|null  $updatedSince  Solo los juegos modificados en IGDB después de esta fecha.
     * @param  (Closure(int $lastId, int $fetchedInPage, int $savedInPage): void)|null  $afterPage  Se llama tras guardar cada página.
     *                                                                                              Pueden guardarse menos de los recibidos (p. ej., sin nombre).
     * @return int Número de juegos guardados.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function sync(?CarbonInterface $updatedSince = null, int $afterId = 0, ?Closure $afterPage = null): int
    {
        $saved = 0;

        do {
            $results = $this->client->query('games', sprintf(
                'fields %s; where %s; sort id asc; limit %d;',
                self::FIELDS,
                $this->filter($updatedSince, $afterId),
                self::PAGE_SIZE,
            ));

            Sleep::for(self::DELAY_BETWEEN_REQUESTS_MS)->milliseconds();

            if ($results === []) {
                break;
            }

            $savedInPage = $this->save($results);

            $saved += $savedInPage;
            $afterId = end($results)['id'];

            if ($afterPage !== null) {
                $afterPage($afterId, count($results), $savedInPage);
            }
        } while (count($results) === self::PAGE_SIZE);

        return $saved;
    }

    /**
     * Descarga y guarda un único juego, sea o no una edición de otro.
     *
     * @return Game|null null si IGDB no tiene ningún juego válido (con nombre) con ese ID.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function syncOne(int $igdbId): ?Game
    {
        $results = $this->client->query('games', sprintf('fields %s; where id = %d;', self::FIELDS, $igdbId));

        if ($this->save($results) === 0) {
            return null;
        }

        return Game::firstWhere('igdb_id', $igdbId);
    }

    /**
     * Vuelve a descargar un lote de juegos concretos (máximo PAGE_SIZE), sean o no ediciones de otro.
     *
     * @param  list<int>  $igdbIds
     * @return int Número de juegos guardados.
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    public function syncMany(array $igdbIds): int
    {
        if ($igdbIds === []) {
            return 0;
        }

        $results = $this->client->query('games', sprintf(
            'fields %s; where id = (%s); limit %d;',
            self::FIELDS,
            implode(',', array_map('intval', $igdbIds)),
            self::PAGE_SIZE,
        ));

        Sleep::for(self::DELAY_BETWEEN_REQUESTS_MS)->milliseconds();

        return $this->save($results);
    }

    private function filter(?CarbonInterface $updatedSince, int $afterId): string
    {
        $conditions = [sprintf('id > %d', $afterId), 'version_parent = null'];

        if ($updatedSince !== null) {
            $conditions[] = sprintf('updated_at > %d', $updatedSince->getTimestamp());
        }

        return implode(' & ', $conditions);
    }

    /**
     * Guarda una página de juegos de IGDB, creándolos o actualizándolos.
     * Descarta los que no tienen nombre, porque no se pueden mostrar ni buscar.
     *
     * @param  array<int, array<string, mixed>>  $games
     * @return int Número de juegos guardados.
     */
    private function save(array $games): int
    {
        $games = array_values(array_filter($games, fn (array $game): bool => filled($game['name'] ?? null)));

        if ($games === []) {
            return 0;
        }

        DB::transaction(function () use ($games): void {
            $rows = $this->gameRows($games);
            Game::upsert($rows, ['igdb_id'], array_keys(Arr::except($rows[0], 'igdb_id')));

            /** @var Collection<int, int> $localIds ID de IGDB => ID local */
            $localIds = Game::whereIn('igdb_id', array_column($games, 'id'))->pluck('id', 'igdb_id');

            $this->saveClassifications($games, $localIds);
            $this->saveRelations($games, $localIds);
        });

        return count($games);
    }

    /**
     * @param  list<array<string, mixed>>  $games
     * @return list<array<string, mixed>>
     */
    private function gameRows(array $games): array
    {
        $slugs = $this->uniqueSlugs($games);

        return array_map(fn (array $game): array => [
            'igdb_id' => $game['id'],
            'name' => $game['name'],
            'slug' => $slugs[$game['id']],
            'summary' => $game['summary'] ?? null,
            'cover_image_id' => $game['cover']['image_id'] ?? null,
            'first_release_date' => isset($game['first_release_date'])
                ? Carbon::createFromTimestampUTC($game['first_release_date'])->toDateString()
                : null,
            'rating' => isset($game['total_rating']) ? round($game['total_rating'], 2) : null,
            'rating_count' => $game['total_rating_count'] ?? null,
            'game_type' => isset($game['game_type']) ? GameType::tryFrom($game['game_type'])?->value : null,
            'igdb_updated_at' => isset($game['updated_at'])
                ? Carbon::createFromTimestampUTC($game['updated_at'])->toDateTimeString()
                : null,
        ], $games);
    }

    /**
     * Usa el slug de IGDB salvo que ya lo tenga otro juego del catálogo (p. ej. uno
     * creado a mano) u otro de la misma página. En ese caso le añade el ID de IGDB
     * y, si también está cogido, un contador ("doom-472-2").
     *
     * @param  list<array<string, mixed>>  $games
     * @return array<int, string> ID de IGDB => slug
     */
    private function uniqueSlugs(array $games): array
    {
        $candidates = [];

        foreach ($games as $game) {
            $candidates[$game['id']] = $game['slug'] ?? Str::slug($game['name']);
        }

        /** @var array<string, int|false|null> $owners slug => ID de IGDB del juego que lo usa (null: creado a mano; false: libre) */
        $owners = array_replace(
            array_fill_keys(array_values($candidates), false),
            Game::whereIn('slug', array_values($candidates))->pluck('igdb_id', 'slug')->all(),
        );
        $slugs = [];

        foreach ($candidates as $igdbId => $slug) {
            $attempt = 1;
            $unique = $slug;

            while ($this->isSlugTaken($unique, $igdbId, $owners, $slugs)) {
                $unique = $attempt === 1 ? "{$slug}-{$igdbId}" : "{$slug}-{$igdbId}-{$attempt}";
                $attempt++;
            }

            $slugs[$igdbId] = $unique;
        }

        return $slugs;
    }

    /**
     * @param  array<string, int|false|null>  $owners  Slugs ya consultados en la base de datos (se amplía).
     * @param  array<int, string>  $assigned  Slugs asignados antes en esta página.
     */
    private function isSlugTaken(string $slug, int $igdbId, array &$owners, array $assigned): bool
    {
        if (in_array($slug, $assigned, true)) {
            return true;
        }

        if (! array_key_exists($slug, $owners)) {
            $owner = Game::where('slug', $slug)->first(['igdb_id']);
            $owners[$slug] = $owner === null ? false : $owner->igdb_id;
        }

        return $owners[$slug] !== false && $owners[$slug] !== $igdbId;
    }

    /**
     * Sustituye los géneros, temas, plataformas, modos y franquicias de los juegos.
     *
     * @param  list<array<string, mixed>>  $games
     * @param  Collection<int, int>  $localIds
     */
    private function saveClassifications(array $games, Collection $localIds): void
    {
        foreach (self::CLASSIFICATIONS as $relation => $fields) {
            $pivot = (new Game)->{$relation}();
            $pivotTable = $pivot->getTable();
            $gameKey = $pivot->getForeignPivotKeyName();
            $relatedKey = $pivot->getRelatedPivotKeyName();

            $referencedIds = collect($games)->flatMap(fn (array $game): array => $this->igdbIds($game, $fields))->unique();
            $relatedIds = $pivot->getRelated()->newQuery()->whereIn('igdb_id', $referencedIds)->pluck('id', 'igdb_id');

            $rows = [];

            foreach ($games as $game) {
                foreach ($this->igdbIds($game, $fields) as $referencedId) {
                    if ($relatedIds->has($referencedId)) {
                        $rows[] = [$gameKey => $localIds[$game['id']], $relatedKey => $relatedIds[$referencedId]];
                    }
                }
            }

            DB::table($pivotTable)->whereIn($gameKey, $localIds->values())->delete();

            foreach (array_chunk($rows, 1000) as $chunk) {
                DB::table($pivotTable)->insert($chunk);
            }
        }
    }

    /**
     * Sustituye las relaciones con otros juegos (DLC, remakes, similares…).
     *
     * @param  list<array<string, mixed>>  $games
     * @param  Collection<int, int>  $localIds
     */
    private function saveRelations(array $games, Collection $localIds): void
    {
        $rows = [];

        foreach ($games as $game) {
            foreach (self::RELATIONS as $field => $type) {
                foreach ($this->igdbIds($game, [$field]) as $relatedIgdbId) {
                    $rows[] = [
                        'game_id' => $localIds[$game['id']],
                        'related_igdb_id' => $relatedIgdbId,
                        'type' => $type->value,
                    ];
                }
            }
        }

        GameRelation::whereIn('game_id', $localIds->values())->delete();

        foreach (array_chunk($rows, 1000) as $chunk) {
            GameRelation::insert($chunk);
        }
    }

    /**
     * IDs referenciados por uno o varios campos (cada uno puede ser un ID o una lista).
     *
     * @param  array<string, mixed>  $game
     * @param  list<string>  $fields
     * @return list<int>
     */
    private function igdbIds(array $game, array $fields): array
    {
        $ids = [];

        foreach ($fields as $field) {
            array_push($ids, ...Arr::wrap($game[$field] ?? []));
        }

        return array_values(array_unique($ids));
    }
}
