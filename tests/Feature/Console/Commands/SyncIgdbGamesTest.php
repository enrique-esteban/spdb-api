<?php

namespace Tests\Feature\Console\Commands;

use App\Enums\GameRelationType;
use App\Enums\GameType;
use App\Models\Franchise;
use App\Models\Game;
use App\Models\GameRelation;
use App\Models\Genre;
use App\Models\IgdbGameSync;
use App\Models\Platform;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SyncIgdbGamesTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const TOKEN_URL = 'id.twitch.tv/oauth2/token';

    private const GAMES_URL = 'api.igdb.com/v4/games';

    private const COUNT_URL = 'api.igdb.com/v4/games/count';

    /**
     * @param  mixed  $gamesResponse  Respuesta (o secuencia) del endpoint "games".
     */
    private function fakeIgdb(mixed $gamesResponse, int $count = 1): void
    {
        Sleep::fake();
        Http::preventStrayRequests();

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000]),
            self::COUNT_URL => Http::response(['count' => $count]),
            self::GAMES_URL => $gamesResponse,
        ]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function gamesWithIds(array $ids): array
    {
        return array_map(fn (int $id): array => ['id' => $id, 'name' => "Game {$id}", 'slug' => "game-{$id}"], $ids);
    }

    private function assertGamesQuerySent(string $expectedFragment): void
    {
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), self::GAMES_URL)
            && str_contains($request->body(), $expectedFragment));
    }

    public function test_saves_game_attributes_from_igdb(): void
    {
        $this->fakeIgdb(Http::response([[
            'id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'slug' => 'the-witcher-3-wild-hunt',
            'summary' => 'Geralt hunts monsters.',
            'cover' => ['id' => 480513, 'image_id' => 'coaarl'],
            'first_release_date' => 1431993600,
            'total_rating' => 92.75125974548594,
            'total_rating_count' => 3120,
            'game_type' => 0,
            'updated_at' => 1795348607,
        ]]));

        $this->artisan('igdb:sync-games')
            ->expectsOutputToContain('1 juegos sincronizados.')
            ->assertSuccessful();

        $this->assertDatabaseHas('games', [
            'igdb_id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'slug' => 'the-witcher-3-wild-hunt',
            'summary' => 'Geralt hunts monsters.',
            'cover_image_id' => 'coaarl',
            'first_release_date' => '2015-05-19',
            'rating' => '92.75',
            'rating_count' => 3120,
            'game_type' => GameType::MainGame->value,
            'igdb_updated_at' => '2026-11-22 11:56:47',
        ]);
    }

    public function test_links_known_classifications_and_ignores_unknown_ones(): void
    {
        $rpg = Genre::factory()->create(['igdb_id' => 12]);
        $ps5 = Platform::factory()->create(['igdb_id' => 167]);
        $mainFranchise = Franchise::factory()->create(['igdb_id' => 452]);
        $otherFranchise = Franchise::factory()->create(['igdb_id' => 900]);
        $this->fakeIgdb(Http::response([[
            'id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'genres' => [12, 31],
            'platforms' => [167],
            'franchise' => 452,
            'franchises' => [452, 900],
        ]]));

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $game = Game::where('igdb_id', 1942)->sole();
        $this->assertSame([$rpg->id], $game->genres()->pluck('genres.id')->all());
        $this->assertSame([$ps5->id], $game->platforms()->pluck('platforms.id')->all());
        $this->assertEqualsCanonicalizing(
            [$mainFranchise->id, $otherFranchise->id],
            $game->franchises()->pluck('franchises.id')->all(),
        );
    }

    public function test_stores_relations_with_other_games_even_if_they_are_not_in_the_catalog(): void
    {
        $this->fakeIgdb(Http::response([[
            'id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'parent_game' => 100,
            'dlcs' => [157580],
            'similar_games' => [119133, 27421],
        ]]));

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $relations = Game::where('igdb_id', 1942)->sole()->gameRelations()
            ->orderBy('related_igdb_id')
            ->get()
            ->map(fn (GameRelation $relation): array => [$relation->type, $relation->related_igdb_id])
            ->all();

        $this->assertSame([
            [GameRelationType::Parent, 100],
            [GameRelationType::Similar, 27421],
            [GameRelationType::Similar, 119133],
            [GameRelationType::Dlc, 157580],
        ], $relations);
    }

    public function test_resolves_a_relation_once_the_related_game_is_in_the_catalog(): void
    {
        $dlc = Game::factory()->create(['igdb_id' => 157580]);
        $this->fakeIgdb(Http::response([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'dlcs' => [157580]]]));

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $relation = Game::where('igdb_id', 1942)->sole()->gameRelations()->sole();
        $this->assertTrue($relation->relatedGame->is($dlc));
    }

    public function test_resync_replaces_classifications_and_relations_instead_of_accumulating_them(): void
    {
        $oldGenre = Genre::factory()->create(['igdb_id' => 5]);
        $newGenre = Genre::factory()->create(['igdb_id' => 12]);
        $game = Game::factory()->create(['igdb_id' => 1942, 'name' => 'Old Name']);
        $game->genres()->attach($oldGenre);
        GameRelation::factory()->for($game)->create(['related_igdb_id' => 1, 'type' => GameRelationType::Similar]);
        $this->fakeIgdb(Http::response([[
            'id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'genres' => [12],
            'similar_games' => [2],
        ]]));

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $this->assertSame(1, Game::count());
        $this->assertSame('The Witcher 3: Wild Hunt', $game->refresh()->name);
        $this->assertSame([$newGenre->id], $game->genres()->pluck('genres.id')->all());
        $this->assertSame([2], $game->gameRelations()->pluck('related_igdb_id')->all());
    }

    public function test_appends_igdb_id_to_slugs_taken_by_another_game(): void
    {
        Game::factory()->create(['igdb_id' => null, 'slug' => 'doom']);
        $this->fakeIgdb(Http::response([
            ['id' => 472, 'name' => 'Doom', 'slug' => 'doom'],
            ['id' => 7351, 'name' => 'Doom', 'slug' => 'doom'],
        ]), count: 2);

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $this->assertSame('doom-472', Game::where('igdb_id', 472)->value('slug'));
        $this->assertSame('doom-7351', Game::where('igdb_id', 7351)->value('slug'));
    }

    public function test_keeps_counting_up_when_the_slug_with_igdb_id_is_also_taken(): void
    {
        Game::factory()->create(['igdb_id' => null, 'slug' => 'doom']);
        Game::factory()->create(['igdb_id' => null, 'slug' => 'doom-472']);
        $this->fakeIgdb(Http::response([
            ['id' => 472, 'name' => 'Doom', 'slug' => 'doom'],
            ['id' => 900, 'name' => 'Doom Clone', 'slug' => 'doom-472-2'],
        ]), count: 2);

        $this->artisan('igdb:sync-games')->assertSuccessful();

        $this->assertSame('doom-472-2', Game::where('igdb_id', 472)->value('slug'));
        $this->assertSame('doom-472-2-900', Game::where('igdb_id', 900)->value('slug'));
    }

    public function test_skips_games_without_a_name(): void
    {
        $this->fakeIgdb(Http::response([['id' => 1], ['id' => 2, 'name' => 'Named Game']]), count: 2);

        $this->artisan('igdb:sync-games')
            ->expectsOutputToContain('1 juegos sincronizados.')
            ->assertSuccessful();

        $this->assertSame([2], Game::pluck('igdb_id')->all());
    }

    public function test_pages_through_all_games_excluding_editions_of_other_games(): void
    {
        $this->fakeIgdb(Http::sequence()
            ->push($this->gamesWithIds(range(1, 500)))
            ->push($this->gamesWithIds([600])), count: 501);

        $this->artisan('igdb:sync-games')
            ->expectsOutputToContain('501 juegos sincronizados.')
            ->assertSuccessful();

        $this->assertGamesQuerySent('where id > 0 & version_parent = null; sort id asc; limit 500;');
        $this->assertGamesQuerySent('where id > 500 & version_parent = null; sort id asc; limit 500;');
        $this->assertSame(501, Game::count());
        Sleep::assertSleptTimes(2);
    }

    public function test_since_option_only_requests_games_updated_after_that_date(): void
    {
        $this->fakeIgdb(Http::response([]), count: 0);

        $this->artisan('igdb:sync-games', ['--since' => '2026-11-01'])->assertSuccessful();

        $this->assertGamesQuerySent('where id > 0 & version_parent = null & updated_at > 1793491200;');
    }

    public function test_since_option_rejects_an_invalid_date(): void
    {
        Http::preventStrayRequests();

        $this->artisan('igdb:sync-games', ['--since' => 'not a date'])
            ->expectsOutputToContain('«not a date» no es una fecha válida.')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_changed_option_requests_games_updated_since_the_last_completed_sync_started(): void
    {
        $this->travelTo('2026-11-20 10:00:00');
        $this->fakeIgdb(Http::response([]), count: 0);
        $this->artisan('igdb:sync-games')->assertSuccessful();
        $this->travelTo('2026-11-22 10:00:00');

        $this->artisan('igdb:sync-games', ['--changed' => true])->assertSuccessful();

        $this->assertGamesQuerySent('updated_at > 1795168800;');
    }

    public function test_changed_option_does_not_depend_on_the_cache(): void
    {
        IgdbGameSync::factory()->create(['started_at' => '2026-11-20 10:00:00']);
        $this->fakeIgdb(Http::response([]), count: 0);
        $this->artisan('cache:clear')->assertSuccessful();

        $this->artisan('igdb:sync-games', ['--changed' => true])->assertSuccessful();

        $this->assertGamesQuerySent('updated_at > 1795168800;');
    }

    public function test_changed_option_fails_when_no_sync_has_completed_yet(): void
    {
        Http::preventStrayRequests();

        $this->artisan('igdb:sync-games', ['--changed' => true])
            ->expectsOutputToContain('Todavía no se ha completado ninguna sincronización.')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_changed_option_ignores_syncs_limited_by_since(): void
    {
        $this->travelTo('2026-11-20 10:00:00');
        $this->fakeIgdb(Http::response([]), count: 0);
        $this->artisan('igdb:sync-games')->assertSuccessful();
        $this->travelTo('2026-11-21 10:00:00');
        $this->artisan('igdb:sync-games', ['--since' => '2026-11-21'])->assertSuccessful();

        $this->artisan('igdb:sync-games', ['--changed' => true])->assertSuccessful();

        $this->assertGamesQuerySent('updated_at > 1795168800;');
    }

    public function test_keeps_saved_pages_and_can_resume_after_igdb_fails(): void
    {
        $this->fakeIgdb(Http::sequence()
            ->push($this->gamesWithIds(range(1, 500)))
            ->pushFailedConnection()
            ->push($this->gamesWithIds([600])), count: 501);

        $this->artisan('igdb:sync-games', ['--since' => '2026-11-01'])
            ->expectsOutputToContain('Continúa con: php artisan igdb:sync-games --resume')
            ->assertFailed();
        $this->assertSame(500, Game::count());

        $this->artisan('igdb:sync-games', ['--resume' => true])
            ->expectsOutputToContain('Reanudando a partir del juego de IGDB con ID 500.')
            ->assertSuccessful();

        $this->assertGamesQuerySent('where id > 500 & version_parent = null & updated_at > 1793491200;');
        $this->assertSame(501, Game::count());
        $this->assertFalse(IgdbGameSync::interrupted()->exists());
    }

    public function test_resume_option_fails_when_there_is_no_interrupted_sync(): void
    {
        Http::preventStrayRequests();

        $this->artisan('igdb:sync-games', ['--resume' => true])
            ->expectsOutputToContain('No hay ninguna sincronización interrumpida que reanudar.')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_catalog_option_only_refreshes_games_already_in_the_catalog(): void
    {
        Game::factory()->create(['igdb_id' => 1942, 'rating' => 50, 'rating_count' => 10]);
        Game::factory()->create(['igdb_id' => 7346, 'rating' => null, 'rating_count' => null]);
        Game::factory()->create(['igdb_id' => null]);
        $this->fakeIgdb(Http::response([
            ['id' => 1942, 'name' => 'The Witcher 3', 'total_rating' => 92.7, 'total_rating_count' => 3120],
            ['id' => 7346, 'name' => 'Zelda: Breath of the Wild', 'total_rating' => 95.1, 'total_rating_count' => 2500],
        ]));

        $this->artisan('igdb:sync-games', ['--catalog' => true])
            ->expectsOutputToContain('2 juegos sincronizados.')
            ->assertSuccessful();

        $this->assertGamesQuerySent('where id = (1942,7346); limit 500;');
        $this->assertSame(3120, Game::firstWhere('igdb_id', 1942)->rating_count);
        $this->assertSame(2500, Game::firstWhere('igdb_id', 7346)->rating_count);
        $this->assertSame(3, Game::count());
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), self::COUNT_URL));
    }

    public function test_catalog_option_cannot_be_combined_with_other_filters(): void
    {
        Http::preventStrayRequests();

        $this->artisan('igdb:sync-games', ['--catalog' => true, '--changed' => true])
            ->expectsOutputToContain('--catalog no admite --since, --changed ni --resume.')
            ->assertFailed();

        Http::assertNothingSent();
    }
}
