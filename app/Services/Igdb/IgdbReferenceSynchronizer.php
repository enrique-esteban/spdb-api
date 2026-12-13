<?php

namespace App\Services\Igdb;

use App\Models\Franchise;
use App\Models\GameMode;
use App\Models\Genre;
use App\Models\Platform;
use App\Models\Theme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Sleep;
use InvalidArgumentException;

/**
 * Descarga de IGDB las tablas de referencia completas (géneros, plataformas…)
 * y las guarda en local, creando o actualizando cada registro por su ID de IGDB.
 * Los registros sin nombre se descartan.
 */
class IgdbReferenceSynchronizer
{
    /** Máximo de resultados que IGDB devuelve por petición. */
    public const PAGE_SIZE = 500;

    /** IGDB admite 4 peticiones por segundo. */
    private const DELAY_BETWEEN_REQUESTS_MS = 250;

    /**
     * Endpoint de IGDB => modelo local y campos que se copian.
     *
     * @var array<string, array{model: class-string<Model>, fields: list<string>}>
     */
    private const ENDPOINTS = [
        'genres' => ['model' => Genre::class, 'fields' => ['name', 'slug']],
        'themes' => ['model' => Theme::class, 'fields' => ['name', 'slug']],
        'platforms' => ['model' => Platform::class, 'fields' => ['name', 'slug', 'abbreviation']],
        'game_modes' => ['model' => GameMode::class, 'fields' => ['name', 'slug']],
        'franchises' => ['model' => Franchise::class, 'fields' => ['name', 'slug']],
    ];

    public function __construct(private readonly IgdbClient $client) {}

    /**
     * @return list<string>
     */
    public function endpoints(): array
    {
        return array_keys(self::ENDPOINTS);
    }

    /**
     * Sincroniza un endpoint completo, página a página.
     *
     * Pagina por cursor de ID ("where id > último") en lugar de por offset,
     * que en IGDB es lento y poco fiable con valores altos.
     *
     * @return int Número de registros guardados (sin contar los descartados por no tener nombre).
     *
     * @throws InvalidArgumentException si el endpoint no es de referencia.
     * @throws ConnectionException
     * @throws RequestException
     */
    public function sync(string $endpoint): int
    {
        if (! isset(self::ENDPOINTS[$endpoint])) {
            throw new InvalidArgumentException("«{$endpoint}» no es un endpoint de referencia de IGDB.");
        }

        ['model' => $model, 'fields' => $fields] = self::ENDPOINTS[$endpoint];

        $lastId = 0;
        $saved = 0;

        do {
            $results = $this->client->query($endpoint, sprintf(
                'fields %s; where id > %d; sort id asc; limit %d;',
                implode(', ', $fields),
                $lastId,
                self::PAGE_SIZE,
            ));

            Sleep::for(self::DELAY_BETWEEN_REQUESTS_MS)->milliseconds();

            if ($results === []) {
                break;
            }

            $lastId = end($results)['id'];
            $named = array_filter($results, fn (array $item): bool => filled($item['name'] ?? null));

            if ($named === []) {
                continue;
            }

            $rows = array_map(fn (array $item): array => [
                'igdb_id' => $item['id'],
                ...array_combine($fields, array_map(fn (string $field): mixed => $item[$field] ?? null, $fields)),
            ], array_values($named));

            $model::upsert($rows, ['igdb_id'], $fields);

            $saved += count($rows);
        } while (count($results) === self::PAGE_SIZE);

        return $saved;
    }
}
