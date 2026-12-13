<?php

namespace App\Models;

use Database\Factories\FranchiseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'igdb_id',
    'name',
    'slug',
])]
class Franchise extends Model
{
    /** @use HasFactory<FranchiseFactory> */
    use HasFactory;

    /**
     * @return BelongsToMany<Game, $this>
     */
    public function games(): BelongsToMany
    {
        return $this->belongsToMany(Game::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'igdb_id' => 'integer',
        ];
    }
}
