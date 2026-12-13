<?php

namespace App\Models;

use App\Enums\GameRelationType;
use Database\Factories\GameRelationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'game_id',
    'related_igdb_id',
    'type',
])]
class GameRelation extends Model
{
    /** @use HasFactory<GameRelationFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return BelongsTo<Game, $this>
     */
    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    /**
     * El juego relacionado, o null mientras no se haya importado al catálogo.
     *
     * @return BelongsTo<Game, $this>
     */
    public function relatedGame(): BelongsTo
    {
        return $this->belongsTo(Game::class, 'related_igdb_id', 'igdb_id');
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'related_igdb_id' => 'integer',
            'type' => GameRelationType::class,
        ];
    }
}
