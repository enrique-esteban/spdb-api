<?php

namespace Tests\Feature\Api;

use App\Enums\GameRelationType;
use App\Enums\GameType;
use App\Models\Franchise;
use App\Models\Game;
use App\Models\GameRelation;
use App\Models\Genre;
use App\Models\Platform;
use App\Models\Review;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class GameControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_index_lists_games_by_rating_descending_with_unrated_games_last(): void
    {
        Game::factory()->create(['name' => 'Unrated', 'rating' => null]);
        Game::factory()->create(['name' => 'Average', 'rating' => 60]);
        Game::factory()->create(['name' => 'Masterpiece', 'rating' => 95]);

        $response = $this->getJson(route('games.index'));

        $response->assertOk();
        $this->assertSame(['Masterpiece', 'Average', 'Unrated'], $response->json('data.*.name'));
    }

    public function test_index_sorts_by_name_ascending(): void
    {
        Game::factory()->create(['name' => 'Celeste']);
        Game::factory()->create(['name' => 'Amnesia']);
        Game::factory()->create(['name' => 'Braid']);

        $response = $this->getJson(route('games.index', ['sort' => 'name']));

        $this->assertSame(['Amnesia', 'Braid', 'Celeste'], $response->json('data.*.name'));
    }

    public function test_index_searches_by_name_case_insensitively(): void
    {
        Game::factory()->create(['name' => 'Hollow Knight']);
        Game::factory()->create(['name' => 'Celeste']);

        $response = $this->getJson(route('games.index', ['q' => 'hOLLow']));

        $this->assertSame(['Hollow Knight'], $response->json('data.*.name'));
    }

    public function test_index_treats_like_wildcards_in_the_search_term_literally(): void
    {
        Game::factory()->create(['name' => '100% Orange Juice']);
        Game::factory()->create(['name' => '100 Doors']);

        $response = $this->getJson(route('games.index', ['q' => '100%']));

        $this->assertSame(['100% Orange Juice'], $response->json('data.*.name'));
    }

    public function test_index_filters_by_platform_genre_and_franchise_slugs(): void
    {
        $switch = Platform::factory()->create(['slug' => 'switch']);
        $platformer = Genre::factory()->create(['slug' => 'platform']);
        $mario = Franchise::factory()->create(['slug' => 'mario']);

        $match = Game::factory()->create(['name' => 'Mario Odyssey']);
        $match->platforms()->attach($switch);
        $match->genres()->attach($platformer);
        $match->franchises()->attach($mario);

        $otherFranchise = Game::factory()->create(['name' => 'Celeste']);
        $otherFranchise->platforms()->attach($switch);
        $otherFranchise->genres()->attach($platformer);

        $response = $this->getJson(route('games.index', [
            'platform' => 'switch',
            'genre' => 'platform',
            'franchise' => 'mario',
        ]));

        $this->assertSame(['Mario Odyssey'], $response->json('data.*.name'));
    }

    public function test_index_filters_by_release_year_range_inclusively(): void
    {
        Game::factory()->create(['name' => 'Too Old', 'first_release_date' => '1999-12-31']);
        Game::factory()->create(['name' => 'First Day', 'first_release_date' => '2000-01-01']);
        Game::factory()->create(['name' => 'Last Day', 'first_release_date' => '2005-12-31']);
        Game::factory()->create(['name' => 'Too New', 'first_release_date' => '2006-01-01']);

        $response = $this->getJson(route('games.index', ['year_from' => 2000, 'year_to' => 2005, 'sort' => 'release']));

        $this->assertSame(['First Day', 'Last Day'], $response->json('data.*.name'));
    }

    public function test_index_filters_by_release_year_upper_bound_alone(): void
    {
        Game::factory()->create(['name' => 'Classic', 'first_release_date' => '1994-03-19']);
        Game::factory()->create(['name' => 'Modern', 'first_release_date' => '2017-03-03']);

        $response = $this->getJson(route('games.index', ['year_to' => 1995]));

        $response->assertOk();
        $this->assertSame(['Classic'], $response->json('data.*.name'));
    }

    public function test_index_filters_by_game_type(): void
    {
        Game::factory()->create(['name' => 'Base Game', 'game_type' => GameType::MainGame]);
        Game::factory()->create(['name' => 'Some DLC', 'game_type' => GameType::DlcAddon]);

        $response = $this->getJson(route('games.index', ['type' => GameType::MainGame->value]));

        $this->assertSame(['Base Game'], $response->json('data.*.name'));
    }

    public function test_index_excludes_games_with_fewer_votes_than_requested(): void
    {
        Game::factory()->create(['name' => 'Few Votes', 'rating' => 99, 'rating_count' => 3]);
        Game::factory()->create(['name' => 'Unknown Votes', 'rating' => 98, 'rating_count' => null]);
        Game::factory()->create(['name' => 'Exactly Enough', 'rating' => 90, 'rating_count' => 50]);

        $response = $this->getJson(route('games.index', ['min_votes' => 50]));

        $this->assertSame(['Exactly Enough'], $response->json('data.*.name'));
    }

    public function test_index_sorts_by_number_of_votes(): void
    {
        Game::factory()->create(['name' => 'Niche', 'rating_count' => 12]);
        Game::factory()->create(['name' => 'Unknown', 'rating_count' => null]);
        Game::factory()->create(['name' => 'Popular', 'rating_count' => 4000]);

        $response = $this->getJson(route('games.index', ['sort' => '-votes']));

        $this->assertSame(['Popular', 'Niche', 'Unknown'], $response->json('data.*.name'));
    }

    public function test_index_paginates_with_the_requested_page_size(): void
    {
        Game::factory()->count(3)->create();

        $response = $this->getJson(route('games.index', ['per_page' => 2]));

        $response->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.last_page', 2);
    }

    #[TestWith(['sort', 'popularity', 'El valor de orden no es válido.'])]
    #[TestWith(['per_page', 49, 'El campo resultados por página no puede ser mayor que 48.'])]
    #[TestWith(['year_to', 1990, 'El campo año hasta debe ser mayor o igual que 2000.'])]
    public function test_index_rejects_invalid_parameters(string $field, string|int $value, string $message): void
    {
        $response = $this->getJson(route('games.index', ['year_from' => 2000, $field => $value]));

        $response->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);
    }

    public function test_show_returns_the_full_game_sheet_by_slug(): void
    {
        $game = Game::factory()->create(['slug' => 'hades', 'cover_image_id' => 'co39vc']);
        $game->platforms()->attach(Platform::factory()->create(['abbreviation' => 'PC']));
        $game->franchises()->attach(Franchise::factory()->create(['name' => 'Hades']));

        $sequel = Game::factory()->create(['name' => 'Hades II']);
        GameRelation::factory()->create([
            'game_id' => $game->id,
            'related_igdb_id' => $sequel->igdb_id,
            'type' => GameRelationType::Similar,
        ]);
        GameRelation::factory()->create([
            'game_id' => $game->id,
            'related_igdb_id' => 999999999,
            'type' => GameRelationType::Dlc,
        ]);

        $response = $this->getJson(route('games.show', 'hades'));

        $response->assertOk()
            ->assertJsonPath('data.slug', 'hades')
            ->assertJsonPath('data.cover_url', 'https://images.igdb.com/igdb/image/upload/t_cover_big/co39vc.jpg')
            ->assertJsonPath('data.platforms.0.abbreviation', 'PC')
            ->assertJsonPath('data.franchises.0.name', 'Hades')
            ->assertJsonCount(1, 'data.related')
            ->assertJsonPath('data.related.0.type', 'similar')
            ->assertJsonPath('data.related.0.game.name', 'Hades II');
    }

    public function test_show_hides_the_user_rating_until_it_reaches_the_minimum_votes(): void
    {
        $game = Game::factory()->create();
        Review::factory()->for($game)->count(Game::USER_RATING_MIN_VOTES - 1)->create(['score' => 9]);

        $response = $this->getJson(route('games.show', $game->slug));

        $response->assertOk()
            ->assertJsonPath('data.user_rating', null)
            ->assertJsonPath('data.user_rating_count', Game::USER_RATING_MIN_VOTES - 1)
            ->assertJsonPath('data.user_rating_min_votes', Game::USER_RATING_MIN_VOTES)
            ->assertJsonPath('data.user_rating_distribution', null);
    }

    public function test_show_includes_the_user_rating_and_its_distribution_once_there_are_enough_votes(): void
    {
        $game = Game::factory()->create();
        Review::factory()->for($game)->count(Game::USER_RATING_MIN_VOTES - 1)->create(['score' => 8]);
        Review::factory()->for($game)->scoreOnly()->create(['score' => 2]);

        $response = $this->getJson(route('games.show', $game->slug));

        $votes = Game::USER_RATING_MIN_VOTES;
        $response->assertOk()
            ->assertJsonPath('data.user_rating_count', Game::USER_RATING_MIN_VOTES)
            ->assertJsonPath('data.user_rating_distribution.1', ['score' => 2, 'count' => 1])
            ->assertJsonPath('data.user_rating_distribution.7', ['score' => 8, 'count' => $votes - 1])
            ->assertJsonPath('data.user_rating_distribution.*.count', [0, 1, 0, 0, 0, 0, 0, $votes - 1, 0, 0]);
        $this->assertEqualsWithDelta((8 * ($votes - 1) + 2) / $votes, $response->json('data.user_rating'), 0.005);
    }

    public function test_show_returns_not_found_for_an_unknown_slug(): void
    {
        $this->getJson(route('games.show', 'does-not-exist'))->assertNotFound();
    }
}
