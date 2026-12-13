<?php

namespace App\Enums;

/**
 * Tipo de juego según el endpoint "game_types" de IGDB.
 */
enum GameType: int
{
    case MainGame = 0;
    case DlcAddon = 1;
    case Expansion = 2;
    case Bundle = 3;
    case StandaloneExpansion = 4;
    case Mod = 5;
    case Episode = 6;
    case Season = 7;
    case Remake = 8;
    case Remaster = 9;
    case ExpandedGame = 10;
    case Port = 11;
    case Fork = 12;
    case Pack = 13;
    case Update = 14;
}
