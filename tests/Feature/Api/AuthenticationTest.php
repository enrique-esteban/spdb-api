<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * Origen del frontend Nuxt: Sanctum solo abre sesión para dominios de SANCTUM_STATEFUL_DOMAINS.
     */
    private const FRONTEND_URL = 'http://localhost:3000';

    private const PASSWORD = 'secret-password-123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader('Referer', self::FRONTEND_URL);
    }

    public function test_register_creates_a_regular_user_and_logs_them_in(): void
    {
        $response = $this->postJson(route('auth.register'), [
            'name' => 'Samus',
            'email' => 'samus@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'is_admin' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Samus')
            ->assertJsonPath('data.email', 'samus@example.com');
        $user = User::where('email', 'samus@example.com')->sole();
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertFalse($user->is_admin);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));
    }

    public function test_register_requires_name_email_and_password(): void
    {
        $this->postJson(route('auth.register'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'email', 'password']);

        $this->assertGuest('web');
    }

    public function test_register_rejects_a_name_or_email_already_taken(): void
    {
        User::factory()->create(['name' => 'Samus', 'email' => 'samus@example.com']);

        $this->postJson(route('auth.register'), [
            'name' => 'Samus',
            'email' => 'samus@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'name' => 'Ya existe una cuenta con ese nombre.',
            'email' => 'Ya existe una cuenta con ese correo electrónico.',
        ]);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_register_rejects_a_password_that_does_not_match_its_confirmation(): void
    {
        $this->postJson(route('auth.register'), [
            'name' => 'Samus',
            'email' => 'samus@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => 'something-else',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }

    public function test_login_starts_a_session_with_valid_credentials(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $response = $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => self::PASSWORD]);

        $response->assertOk()->assertJsonPath('data.id', $user->id);
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_login_rejects_a_wrong_password(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => __('auth.failed')]);

        $this->assertGuest('web');
    }

    public function test_login_is_limited_to_five_attempts_per_minute(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);

        foreach (range(1, 5) as $attempt) {
            $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => 'wrong-password'])
                ->assertUnprocessable();
        }

        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertTooManyRequests();
        $this->assertGuest('web');
    }

    public function test_login_and_register_refuse_requests_that_do_not_come_from_the_frontend(): void
    {
        $user = User::factory()->create(['password' => self::PASSWORD]);
        $this->withoutHeader('Referer');

        $this->postJson(route('auth.login'), ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertBadRequest();
        $this->postJson(route('auth.register'), [
            'name' => 'Samus',
            'email' => 'samus@example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ])->assertBadRequest();

        $this->assertDatabaseMissing('users', ['email' => 'samus@example.com']);
    }

    public function test_logout_ends_the_session(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson(route('auth.logout'))
            ->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_user_returns_the_authenticated_user_without_private_fields(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        $this->actingAs($user, 'web')
            ->getJson(route('auth.user'))
            ->assertOk()
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonMissingPath('data.is_admin')
            ->assertJsonMissingPath('data.password');
    }

    public function test_user_and_logout_require_authentication(): void
    {
        $this->getJson(route('auth.user'))->assertUnauthorized();
        $this->postJson(route('auth.logout'))->assertUnauthorized();
    }
}
