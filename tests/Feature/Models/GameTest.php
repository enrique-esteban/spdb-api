<?php

namespace Tests\Feature\Models;

use App\Models\Game;
use Tests\TestCase;

class GameTest extends TestCase
{
    public function test_cover_url_points_to_the_igdb_cdn_image(): void
    {
        $game = Game::factory()->make(['cover_image_id' => 'co1wyy']);

        $this->assertSame('https://images.igdb.com/igdb/image/upload/t_cover_big/co1wyy.jpg', $game->cover_url);
    }

    public function test_cover_url_is_null_without_cover_image(): void
    {
        $game = Game::factory()->make(['cover_image_id' => null]);

        $this->assertNull($game->cover_url);
    }
}
