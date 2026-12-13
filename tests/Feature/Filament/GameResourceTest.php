<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\Games\GameResource;
use App\Filament\Resources\Games\Pages\CreateGame;
use App\Filament\Resources\Games\Pages\EditGame;
use App\Filament\Resources\Games\Pages\ListGames;
use App\Models\Game;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class GameResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_guests_are_redirected_to_login(): void
    {
        auth()->logout();

        $this->get('/admin/games')->assertRedirect('/admin/login');
    }

    public function test_non_admin_users_cannot_access_the_panel(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/admin/games')->assertForbidden();
    }

    public function test_list_page_shows_games(): void
    {
        $games = Game::factory()->count(3)->create();

        $this->get('/admin/games')->assertOk();

        Livewire::test(ListGames::class)
            ->assertCanSeeTableRecords($games);
    }

    public function test_can_create_a_game_with_auto_generated_slug(): void
    {
        Livewire::test(CreateGame::class)
            ->fillForm(['name' => 'The Legend of Test'])
            ->assertSchemaStateSet(['slug' => 'the-legend-of-test'])
            ->fillForm([
                'igdb_id' => 1942,
                'first_release_date' => '2017-03-03',
                'rating' => 97.5,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('games', [
            'name' => 'The Legend of Test',
            'slug' => 'the-legend-of-test',
            'igdb_id' => 1942,
        ]);
    }

    public function test_create_validates_required_and_unique_fields(): void
    {
        $existing = Game::factory()->create();

        Livewire::test(CreateGame::class)
            ->fillForm([
                'name' => '',
                'slug' => $existing->slug,
                'igdb_id' => $existing->igdb_id,
                'rating' => 150,
            ])
            ->call('create')
            ->assertHasFormErrors([
                'name' => 'required',
                'slug' => 'unique',
                'igdb_id' => 'unique',
                'rating' => 'max',
            ]);
    }

    public function test_can_edit_a_game_keeping_its_own_slug(): void
    {
        $game = Game::factory()->create(['slug' => 'custom-slug']);

        Livewire::test(EditGame::class, ['record' => $game->getRouteKey()])
            ->fillForm(['name' => 'Renamed Game'])
            ->assertSchemaStateSet(['slug' => 'custom-slug'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Renamed Game', $game->refresh()->name);
        $this->assertSame('custom-slug', $game->slug);
    }

    public function test_import_action_saves_game_from_igdb_and_redirects_to_it(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'id.twitch.tv/oauth2/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000]),
            'api.igdb.com/v4/games' => Http::response([[
                'id' => 1942,
                'name' => 'The Witcher 3: Wild Hunt',
                'slug' => 'the-witcher-3-wild-hunt',
            ]]),
        ]);

        $component = Livewire::test(ListGames::class)
            ->callAction('importFromIgdb', data: ['igdb_id' => 1942])
            ->assertHasNoFormErrors()
            ->assertNotified('¡Partida guardada!');

        $game = Game::where('igdb_id', 1942)->sole();
        $component->assertRedirect(GameResource::getUrl('view', ['record' => $game]));
        $this->assertSame('The Witcher 3: Wild Hunt', $game->name);
    }

    public function test_import_action_notifies_and_saves_nothing_when_igdb_is_unreachable(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'id.twitch.tv/oauth2/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000]),
            'api.igdb.com/v4/games' => Http::sequence()
                ->push([['id' => 1942, 'name' => 'The Witcher 3: Wild Hunt']])
                ->pushFailedConnection(),
        ]);

        Livewire::test(ListGames::class)
            ->callAction('importFromIgdb', data: ['igdb_id' => 1942])
            ->assertNotified('No se ha podido importar')
            ->assertNoRedirect();

        $this->assertSame(0, Game::count());
    }

    public function test_import_action_requires_selecting_a_game(): void
    {
        Http::preventStrayRequests();

        Livewire::test(ListGames::class)
            ->callAction('importFromIgdb', data: ['igdb_id' => null])
            ->assertHasActionErrors(['igdb_id' => 'required']);

        Http::assertNothingSent();
    }

    public function test_import_action_rejects_an_id_unknown_to_igdb(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'id.twitch.tv/oauth2/token' => Http::response(['access_token' => 'test-token', 'expires_in' => 5000000]),
            'api.igdb.com/v4/games' => Http::response([]),
        ]);

        Livewire::test(ListGames::class)
            ->callAction('importFromIgdb', data: ['igdb_id' => 999999999])
            ->assertHasActionErrors(['igdb_id']);

        $this->assertSame(0, Game::count());
    }
}
