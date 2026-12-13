<?php

namespace App\Services\Igdb;

use RuntimeException;

class IgdbGameNotFoundException extends RuntimeException
{
    public static function forId(int $igdbId): self
    {
        return new self("No existe ningún juego en IGDB con el ID {$igdbId}.");
    }
}
