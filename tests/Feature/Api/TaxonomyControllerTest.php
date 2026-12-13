<?php

namespace Tests\Feature\Api;

use App\Models\Franchise;
use App\Models\Game;
use App\Models\Platform;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TaxonomyControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_index_orders_by_number_of_games_and_includes_the_count(): void
    {
        Platform::factory()->create(['name' => 'Empty']);
        Platform::factory()->hasAttached(Game::factory()->count(2))->create(['name' => 'Popular']);
        Platform::factory()->hasAttached(Game::factory())->create(['name' => 'Niche']);

        $response = $this->getJson(route('taxonomies.index', 'platforms'));

        $response->assertOk();
        $this->assertSame(['Popular', 'Niche', 'Empty'], $response->json('data.*.name'));
        $this->assertSame([2, 1, 0], $response->json('data.*.games_count'));
    }

    public function test_index_searches_by_name(): void
    {
        Franchise::factory()->create(['name' => 'Final Fantasy']);
        Franchise::factory()->create(['name' => 'Zelda']);

        $response = $this->getJson(route('taxonomies.index', ['franchises', 'q' => 'fantasy']));

        $this->assertSame(['Final Fantasy'], $response->json('data.*.name'));
    }

    public function test_show_returns_the_classification_by_slug(): void
    {
        Franchise::factory()->hasAttached(Game::factory())->create(['slug' => 'zelda', 'name' => 'Zelda']);

        $this->getJson(route('taxonomies.show', ['franchises', 'zelda']))
            ->assertOk()
            ->assertJsonPath('data.name', 'Zelda')
            ->assertJsonPath('data.games_count', 1);
    }

    public function test_show_returns_not_found_for_an_unknown_slug(): void
    {
        $this->getJson(route('taxonomies.show', ['genres', 'nope']))->assertNotFound();
    }

    public function test_unknown_taxonomy_is_not_routed(): void
    {
        $this->getJson('/api/publishers')->assertNotFound();
    }
}
