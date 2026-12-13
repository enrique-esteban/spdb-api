<?php

namespace Tests\Feature\Services\Igdb;

use App\Models\Game;
use App\Models\Genre;
use App\Services\Igdb\IgdbGameImporter;
use App\Services\Igdb\IgdbGameNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IgdbGameImporterTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const TOKEN_URL = 'id.twitch.tv/oauth2/token';

    private const GAMES_URL = 'api.igdb.com/v4/games';

    /**
     * @param  array<int, array<string, mixed>>  $games
     */
    private function fakeIgdb(array $games): void
    {
        Http::preventStrayRequests();

        Http::fake([
            self::TOKEN_URL => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000]),
            self::GAMES_URL => Http::response($games),
        ]);
    }

    private function importer(): IgdbGameImporter
    {
        return $this->app->make(IgdbGameImporter::class);
    }

    public function test_search_returns_options_labelled_with_release_year(): void
    {
        $this->fakeIgdb([
            ['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'first_release_date' => 1431993600],
            ['id' => 7346, 'name' => 'Unreleased Game'],
        ]);

        $options = $this->importer()->search('witcher');

        $this->assertSame([
            1942 => 'The Witcher 3: Wild Hunt (2015)',
            7346 => 'Unreleased Game',
        ], $options);
    }

    public function test_search_escapes_quotes_in_the_search_term(): void
    {
        $this->fakeIgdb([]);

        $this->importer()->search('say "hi"');

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), self::GAMES_URL)
            && str_contains($request->body(), 'search "say \"hi\"";'));
    }

    public function test_search_with_blank_term_does_not_call_igdb(): void
    {
        $this->fakeIgdb([]);

        $this->assertSame([], $this->importer()->search('   '));

        Http::assertNothingSent();
    }

    public function test_option_label_returns_name_and_year_of_the_game(): void
    {
        $this->fakeIgdb([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'first_release_date' => 1431993600]]);

        $this->assertSame('The Witcher 3: Wild Hunt (2015)', $this->importer()->optionLabel(1942));
    }

    public function test_option_label_reuses_label_from_a_previous_search(): void
    {
        $this->fakeIgdb([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'first_release_date' => 1431993600]]);
        $this->importer()->search('witcher');

        $label = $this->importer()->optionLabel(1942);

        $this->assertSame('The Witcher 3: Wild Hunt (2015)', $label);
        Http::assertSentCount(2);
    }

    public function test_option_label_returns_null_for_an_unknown_game(): void
    {
        $this->fakeIgdb([]);

        $this->assertNull($this->importer()->optionLabel(999999999));
    }

    public function test_import_creates_game_from_igdb_data(): void
    {
        $this->fakeIgdb([[
            'id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'slug' => 'the-witcher-3-wild-hunt',
            'summary' => 'Geralt hunts monsters.',
            'cover' => ['id' => 89386, 'image_id' => 'co1wyy'],
            'first_release_date' => 1431993600,
            'total_rating' => 93.456,
        ]]);

        $game = $this->importer()->import(1942);

        $this->assertTrue($game->wasRecentlyCreated);
        $this->assertDatabaseHas('games', [
            'igdb_id' => 1942,
            'name' => 'The Witcher 3: Wild Hunt',
            'slug' => 'the-witcher-3-wild-hunt',
            'summary' => 'Geralt hunts monsters.',
            'cover_image_id' => 'co1wyy',
            'first_release_date' => '2015-05-19',
            'rating' => '93.46',
        ]);
    }

    public function test_import_leaves_optional_fields_empty_when_igdb_omits_them(): void
    {
        $this->fakeIgdb([['id' => 500, 'name' => 'Mystery Game', 'slug' => 'mystery-game']]);

        $this->importer()->import(500);

        $this->assertDatabaseHas('games', [
            'igdb_id' => 500,
            'summary' => null,
            'cover_image_id' => null,
            'first_release_date' => null,
            'rating' => null,
        ]);
    }

    public function test_import_updates_previously_imported_game_instead_of_duplicating_it(): void
    {
        $existing = Game::factory()->create([
            'igdb_id' => 1942,
            'name' => 'Old Name',
            'slug' => 'the-witcher-3-wild-hunt',
        ]);
        $this->fakeIgdb([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'slug' => 'the-witcher-3-wild-hunt']]);

        $game = $this->importer()->import(1942);

        $this->assertFalse($game->wasRecentlyCreated);
        $this->assertTrue($game->is($existing));
        $this->assertSame(1, Game::count());
        $this->assertSame('The Witcher 3: Wild Hunt', $existing->refresh()->name);
        $this->assertSame('the-witcher-3-wild-hunt', $existing->slug);
    }

    public function test_import_appends_igdb_id_when_slug_belongs_to_another_game(): void
    {
        Game::factory()->create(['igdb_id' => null, 'slug' => 'doom']);
        $this->fakeIgdb([['id' => 472, 'name' => 'Doom', 'slug' => 'doom']]);

        $game = $this->importer()->import(472);

        $this->assertSame('doom-472', $game->slug);
    }

    public function test_import_links_the_game_to_its_genres(): void
    {
        $rpg = Genre::factory()->create(['igdb_id' => 12]);
        $this->fakeIgdb([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt', 'genres' => [12]]]);

        $game = $this->importer()->import(1942);

        $this->assertSame([$rpg->id], $game->genres()->pluck('genres.id')->all());
    }

    public function test_import_throws_when_igdb_has_no_game_with_that_id(): void
    {
        $this->fakeIgdb([]);

        $this->expectException(IgdbGameNotFoundException::class);

        try {
            $this->importer()->import(999999999);
        } finally {
            $this->assertSame(0, Game::count());
        }
    }

    public function test_import_throws_when_igdb_no_longer_has_a_game_that_is_in_the_catalog(): void
    {
        Game::factory()->create(['igdb_id' => 1942]);
        $this->fakeIgdb([]);

        $this->expectException(IgdbGameNotFoundException::class);

        $this->importer()->import(1942);
    }

    public function test_import_throws_when_igdb_returns_the_game_without_a_name(): void
    {
        $this->fakeIgdb([['id' => 1942]]);

        $this->expectException(IgdbGameNotFoundException::class);

        try {
            $this->importer()->import(1942);
        } finally {
            $this->assertSame(0, Game::count());
        }
    }
}
