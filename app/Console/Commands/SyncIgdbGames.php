<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\IgdbGameSync;
use App\Services\Igdb\IgdbGameSynchronizer;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;

#[Signature('igdb:sync-games
    {--since= : Solo los juegos modificados en IGDB después de esta fecha (p. ej. 2026-11-01)}
    {--changed : Solo los juegos modificados desde la última sincronización completada}
    {--resume : Continúa una sincronización interrumpida desde el último juego guardado}
    {--catalog : Vuelve a descargar solo los juegos que ya están en el catálogo (p. ej. para refrescar valoraciones)}')]
#[Description('Descarga de IGDB todos los juegos (o los modificados) con sus clasificaciones y relaciones')]
class SyncIgdbGames extends Command
{
    public function handle(IgdbGameSynchronizer $synchronizer): int
    {
        if ($this->option('catalog')) {
            return $this->syncCatalog($synchronizer);
        }

        $run = $this->option('resume') ? $this->interruptedRun() : $this->newRun();

        if ($run === null) {
            return self::FAILURE;
        }

        if ($run->updated_since !== null) {
            $this->components->info("Juegos modificados desde {$run->updated_since->toDateTimeString()} (UTC).");
        }

        try {
            $progressBar = $this->output->createProgressBar($synchronizer->count($run->updated_since, $run->after_igdb_id));

            $saved = $synchronizer->sync(
                $run->updated_since,
                $run->after_igdb_id,
                function (int $lastId, int $fetchedInPage, int $savedInPage) use ($run, $progressBar): void {
                    $run->after_igdb_id = $lastId;
                    $run->saved_count += $savedInPage;
                    $run->save();
                    $progressBar->advance($fetchedInPage);
                },
            );
        } catch (ConnectionException|RequestException $exception) {
            $this->newLine();
            $this->components->error("La sincronización se ha interrumpido: {$exception->getMessage()}");
            $this->components->warn('Lo descargado hasta ahora está guardado. Continúa con: php artisan igdb:sync-games --resume');

            return self::FAILURE;
        }

        $progressBar->finish();
        $this->newLine(2);

        $run->update(['completed_at' => now()]);

        $this->components->info("{$saved} juegos sincronizados.");

        return self::SUCCESS;
    }

    /**
     * Refresca los juegos del catálogo que vienen de IGDB, en lotes del tamaño de página de IGDB.
     */
    private function syncCatalog(IgdbGameSynchronizer $synchronizer): int
    {
        if ($this->option('since') !== null || $this->option('changed') || $this->option('resume')) {
            $this->components->error('--catalog no admite --since, --changed ni --resume.');

            return self::FAILURE;
        }

        $catalog = Game::whereNotNull('igdb_id');
        $progressBar = $this->output->createProgressBar($catalog->count());
        $saved = 0;

        try {
            $catalog->select('igdb_id')->chunkById(IgdbGameSynchronizer::PAGE_SIZE, function ($games) use ($synchronizer, $progressBar, &$saved): void {
                $saved += $synchronizer->syncMany($games->pluck('igdb_id')->all());
                $progressBar->advance($games->count());
            }, 'igdb_id');
        } catch (ConnectionException|RequestException $exception) {
            $this->newLine();
            $this->components->error("La sincronización se ha interrumpido: {$exception->getMessage()}");
            $this->components->warn('Lo descargado hasta ahora está guardado; vuelve a ejecutar el comando para completarla.');

            return self::FAILURE;
        }

        $progressBar->finish();
        $this->newLine(2);

        $this->components->info("{$saved} juegos sincronizados.");

        return self::SUCCESS;
    }

    private function newRun(): ?IgdbGameSync
    {
        if ($this->option('since') !== null && $this->option('changed')) {
            $this->components->error('Usa --since o --changed, no ambas.');

            return null;
        }

        $updatedSince = $this->option('changed') ? $this->lastCompletedRunStart() : $this->sinceOption();

        if ($updatedSince === false) {
            return null;
        }

        return IgdbGameSync::create([
            'updated_since' => $updatedSince,
            'after_igdb_id' => 0,
            'saved_count' => 0,
            'covers_all_changes' => $this->option('since') === null,
            'started_at' => now(),
        ]);
    }

    private function interruptedRun(): ?IgdbGameSync
    {
        if ($this->option('since') !== null || $this->option('changed')) {
            $this->components->error('--resume continúa con los filtros de la sincronización interrumpida; no admite --since ni --changed.');

            return null;
        }

        $run = IgdbGameSync::interrupted()->latest('id')->first();

        if ($run === null) {
            $this->components->error('No hay ninguna sincronización interrumpida que reanudar.');

            return null;
        }

        $this->components->info("Reanudando a partir del juego de IGDB con ID {$run->after_igdb_id}.");

        return $run;
    }

    /**
     * @return CarbonInterface|false false si no hay ninguna sincronización completada que sirva de punto de partida.
     */
    private function lastCompletedRunStart(): CarbonInterface|false
    {
        $run = IgdbGameSync::completed()->where('covers_all_changes', true)->latest('started_at')->first();

        if ($run === null) {
            $this->components->error('Todavía no se ha completado ninguna sincronización. Ejecuta primero igdb:sync-games sin opciones.');

            return false;
        }

        return $run->started_at;
    }

    /**
     * @return CarbonInterface|false|null false si la fecha no es válida.
     */
    private function sinceOption(): CarbonInterface|false|null
    {
        $since = $this->option('since');

        if ($since === null) {
            return null;
        }

        try {
            return Carbon::parse($since, 'UTC');
        } catch (InvalidFormatException) {
            $this->components->error("«{$since}» no es una fecha válida.");

            return false;
        }
    }
}
