<?php

namespace App\Console\Commands;

use App\Services\Igdb\IgdbReferenceSynchronizer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

#[Signature('igdb:sync-reference {endpoints?* : Endpoints a sincronizar (por defecto, todos)}')]
#[Description('Descarga de IGDB los géneros, temas, plataformas, modos de juego y franquicias')]
class SyncIgdbReferenceData extends Command
{
    public function handle(IgdbReferenceSynchronizer $synchronizer): int
    {
        $available = $synchronizer->endpoints();
        $endpoints = $this->argument('endpoints') ?: $available;
        $unknown = array_diff($endpoints, $available);

        if ($unknown !== []) {
            $this->components->error(sprintf(
                'Endpoints desconocidos: %s. Disponibles: %s.',
                implode(', ', $unknown),
                implode(', ', $available),
            ));

            return self::FAILURE;
        }

        foreach ($endpoints as $endpoint) {
            try {
                $saved = $synchronizer->sync($endpoint);
            } catch (ConnectionException|RequestException $exception) {
                $this->components->error("No se ha podido sincronizar «{$endpoint}» desde IGDB: {$exception->getMessage()}");

                return self::FAILURE;
            }

            $this->components->info("«{$endpoint}»: {$saved} registros sincronizados.");
        }

        return self::SUCCESS;
    }
}
