<?php

namespace App\Models;

use Database\Factories\IgdbGameSyncFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Una ejecución de igdb:sync-games.
 *
 * - after_igdb_id: último juego guardado; desde ahí continúa --resume.
 * - covers_all_changes: false si se lanzó con --since, porque puede faltar lo
 *   anterior a esa fecha y no sirve como punto de partida de --changed.
 * - started_at: lo modificado en IGDB después de este momento entra en la siguiente.
 */
#[Fillable([
    'updated_since',
    'after_igdb_id',
    'saved_count',
    'covers_all_changes',
    'started_at',
    'completed_at',
])]
class IgdbGameSync extends Model
{
    /** @use HasFactory<IgdbGameSyncFactory> */
    use HasFactory;

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function completed(Builder $query): Builder
    {
        return $query->whereNotNull('completed_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function interrupted(Builder $query): Builder
    {
        return $query->whereNull('completed_at');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'updated_since' => 'datetime',
            'after_igdb_id' => 'integer',
            'saved_count' => 'integer',
            'covers_all_changes' => 'boolean',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
