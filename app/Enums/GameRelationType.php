<?php

namespace App\Enums;

/**
 * Cómo se relaciona un juego con otro, según los campos de IGDB.
 */
enum GameRelationType: string
{
    /** El juego relacionado es el original (campo "parent_game"). */
    case Parent = 'parent';
    case Dlc = 'dlc';
    case Expansion = 'expansion';
    case StandaloneExpansion = 'standalone_expansion';
    case Remake = 'remake';
    case Remaster = 'remaster';
    case Port = 'port';
    case Similar = 'similar';
}
