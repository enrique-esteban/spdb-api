<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Genre;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class SyncIgdbReferenceDataTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const TOKEN_URL = 'id.twitch.tv/oauth2/token';

    private const IGDB_URL = 'api.igdb.com/v4/';

    /**
     * @param  array<string, mixed>  $endpointResponses  endpoint => respuesta (o secuencia)
     */
    private function fakeIgdb(array $endpointResponses): void
    {
        Http::preventStrayRequests();

        $fakes = [self::TOKEN_URL => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000])];

        foreach ($endpointResponses as $endpoint => $response) {
            $fakes[self::IGDB_URL.$endpoint] = $response;
        }

        Http::fake($fakes);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, slug: string}>
     */
    private function genresWithIds(array $ids): array
    {
        return array_map(fn (int $id): array => ['id' => $id, 'name' => "Genre {$id}", 'slug' => "genre-{$id}"], $ids);
    }

    public function test_syncs_every_reference_endpoint_by_default(): void
    {
        Sleep::fake();
        $this->fakeIgdb([
            'genres' => Http::response([['id' => 12, 'name' => 'Role-playing (RPG)', 'slug' => 'role-playing-rpg']]),
            'themes' => Http::response([['id' => 1, 'name' => 'Action', 'slug' => 'action']]),
            'platforms' => Http::response([['id' => 167, 'name' => 'PlayStation 5', 'slug' => 'ps5--1', 'abbreviation' => 'PS5']]),
            'game_modes' => Http::response([['id' => 3, 'name' => 'Co-operative', 'slug' => 'co-operative']]),
            'franchises' => Http::response([['id' => 596, 'name' => 'The Legend of Zelda', 'slug' => 'the-legend-of-zelda']]),
        ]);

        $this->artisan('igdb:sync-reference')->assertSuccessful();

        $this->assertDatabaseHas('genres', ['igdb_id' => 12, 'name' => 'Role-playing (RPG)', 'slug' => 'role-playing-rpg']);
        $this->assertDatabaseHas('themes', ['igdb_id' => 1, 'name' => 'Action', 'slug' => 'action']);
        $this->assertDatabaseHas('platforms', ['igdb_id' => 167, 'name' => 'PlayStation 5', 'slug' => 'ps5--1', 'abbreviation' => 'PS5']);
        $this->assertDatabaseHas('game_modes', ['igdb_id' => 3, 'name' => 'Co-operative', 'slug' => 'co-operative']);
        $this->assertDatabaseHas('franchises', ['igdb_id' => 596, 'name' => 'The Legend of Zelda', 'slug' => 'the-legend-of-zelda']);
    }

    public function test_only_syncs_the_requested_endpoints(): void
    {
        Sleep::fake();
        $this->fakeIgdb(['genres' => Http::response($this->genresWithIds([12]))]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])->assertSuccessful();

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), self::IGDB_URL)
            && ! str_ends_with($request->url(), self::IGDB_URL.'genres'));
        $this->assertSame(1, Genre::count());
    }

    public function test_requests_the_next_page_after_the_last_id_when_a_page_is_full(): void
    {
        Sleep::fake();
        $this->fakeIgdb([
            'genres' => Http::sequence()
                ->push($this->genresWithIds(range(1, 500)))
                ->push($this->genresWithIds([600])),
        ]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])
            ->expectsOutputToContain('«genres»: 501 registros sincronizados.')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'where id > 0; sort id asc; limit 500;'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'where id > 500; sort id asc; limit 500;'));
        $this->assertSame(501, Genre::count());
    }

    public function test_waits_between_requests_to_respect_the_igdb_rate_limit(): void
    {
        Sleep::fake();
        $this->fakeIgdb([
            'genres' => Http::sequence()
                ->push($this->genresWithIds(range(1, 500)))
                ->push([]),
        ]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])->assertSuccessful();

        Sleep::assertSequence([
            Sleep::for(250)->milliseconds(),
            Sleep::for(250)->milliseconds(),
        ]);
    }

    public function test_updates_previously_synced_records_instead_of_duplicating_them(): void
    {
        Sleep::fake();
        $genre = Genre::factory()->create(['igdb_id' => 12, 'name' => 'Old Name', 'slug' => 'old-name']);
        $this->fakeIgdb(['genres' => Http::response([['id' => 12, 'name' => 'Role-playing (RPG)', 'slug' => 'role-playing-rpg']])]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])->assertSuccessful();

        $this->assertSame(1, Genre::count());
        $this->assertSame('Role-playing (RPG)', $genre->refresh()->name);
        $this->assertSame('role-playing-rpg', $genre->slug);
    }

    public function test_skips_records_without_a_name(): void
    {
        Sleep::fake();
        $this->fakeIgdb(['genres' => Http::response([['id' => 1], ['id' => 12, 'name' => 'Role-playing (RPG)']])]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])
            ->expectsOutputToContain('«genres»: 1 registros sincronizados.')
            ->assertSuccessful();

        $this->assertSame([12], Genre::pluck('igdb_id')->all());
    }

    public function test_fails_without_calling_igdb_when_an_endpoint_is_unknown(): void
    {
        Http::preventStrayRequests();

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres', 'pizzas']])
            ->expectsOutputToContain('Endpoints desconocidos: pizzas.')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_fails_with_a_message_when_igdb_is_unreachable(): void
    {
        Sleep::fake();
        $this->fakeIgdb(['genres' => Http::failedConnection()]);

        $this->artisan('igdb:sync-reference', ['endpoints' => ['genres']])
            ->expectsOutputToContain('No se ha podido sincronizar «genres» desde IGDB')
            ->assertFailed();

        $this->assertSame(0, Genre::count());
    }
}
