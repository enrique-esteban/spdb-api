<?php

namespace Tests\Feature\Api;

use App\Models\Game;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ReviewControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_index_lists_only_written_reviews_newest_first_with_author_name(): void
    {
        $game = Game::factory()->create();
        $author = User::factory()->create(['name' => 'Samus', 'email' => 'samus@example.com']);
        Review::factory()->for($game)->for($author)->create(['title' => 'Older', 'created_at' => now()->subDay()]);
        Review::factory()->for($game)->create(['title' => 'Newer']);
        Review::factory()->for($game)->scoreOnly()->create();
        Review::factory()->create(['title' => 'Other game']);

        $response = $this->getJson(route('games.reviews.index', $game));

        $response->assertOk();
        $this->assertSame(['Newer', 'Older'], $response->json('data.*.title'));
        $this->assertSame(['name' => 'Samus'], $response->json('data.1.author'));
        $response->assertJsonMissingPath('data.1.author.email');
    }

    public function test_upsert_requires_authentication(): void
    {
        $game = Game::factory()->create();

        $this->putJson(route('games.review.upsert', $game), ['score' => 8])->assertUnauthorized();
    }

    public function test_upsert_creates_a_score_only_review_and_updates_the_game_aggregates(): void
    {
        $game = Game::factory()->create();
        Review::factory()->for($game)->count(4)->create(['score' => 6]);
        Sanctum::actingAs($user = User::factory()->create());

        $response = $this->putJson(route('games.review.upsert', $game), ['score' => 10]);

        $response->assertCreated()->assertJsonPath('data.score', 10)->assertJsonPath('data.body', null);
        $this->assertDatabaseHas('reviews', ['user_id' => $user->id, 'game_id' => $game->id, 'score' => 10]);
        $this->assertSame('6.80', $game->fresh()->user_rating);
        $this->assertSame(5, $game->fresh()->user_rating_count);
    }

    public function test_upsert_replaces_the_users_existing_review_instead_of_adding_another(): void
    {
        $game = Game::factory()->create();
        $user = User::factory()->create();
        Review::factory()->for($game)->for($user)->create(['score' => 3, 'title' => 'Meh']);
        Sanctum::actingAs($user);

        $this->putJson(route('games.review.upsert', $game), ['score' => 9])->assertOk();

        $this->assertDatabaseCount('reviews', 1);
        $this->assertDatabaseHas('reviews', ['user_id' => $user->id, 'score' => 9, 'title' => null, 'body' => null]);
        $this->assertSame('9.00', $game->fresh()->user_rating);
    }

    #[TestWith([0])]
    #[TestWith([11])]
    #[TestWith(['diez'])]
    public function test_upsert_rejects_scores_outside_one_to_ten(mixed $score): void
    {
        $game = Game::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson(route('games.review.upsert', $game), ['score' => $score])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('score');
    }

    public function test_upsert_requires_title_and_body_together(): void
    {
        $game = Game::factory()->create();
        Sanctum::actingAs(User::factory()->create());

        $this->putJson(route('games.review.upsert', $game), ['score' => 7, 'body' => str_repeat('Muy bueno. ', 3)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title' => 'El campo título es obligatorio cuando se indica texto.']);
    }

    public function test_show_returns_404_when_the_user_has_not_rated_the_game(): void
    {
        $game = Game::factory()->create();
        Review::factory()->for($game)->create();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson(route('games.review.show', $game))->assertNotFound();
    }

    public function test_destroy_deletes_only_the_users_review_and_updates_the_game_aggregates(): void
    {
        $game = Game::factory()->create();
        $user = User::factory()->create();
        Review::factory()->for($game)->for($user)->create(['score' => 2]);
        $otherReview = Review::factory()->for($game)->create(['score' => 8]);
        Sanctum::actingAs($user);

        $this->deleteJson(route('games.review.destroy', $game))->assertNoContent();

        $this->assertModelExists($otherReview);
        $this->assertDatabaseCount('reviews', 1);
        $this->assertSame('8.00', $game->fresh()->user_rating);
        $this->assertSame(1, $game->fresh()->user_rating_count);
    }
}
