<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 6: registration, login, logout.
 *
 * DatabaseTransactions wraps every test in a transaction and rolls it back,
 * so these tests leave no data in your database.
 */
class AuthTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Pretend every request comes from our React app. Sanctum only
        // creates a cookie session for requests from a known frontend.
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Test Student',
            'email' => 'student@example.test',
            'phone' => '0700123456',
            'password' => 'Secret123',
            'password_confirmation' => 'Secret123',
        ], $overrides);
    }

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'password' => 'Secret123',
        ], $attributes));
    }

    // ---------------------------------------------------------------
    // Registration (REQ-1, REQ-26, REQ-27, REQ-29)
    // ---------------------------------------------------------------

    public function test_register_creates_user_with_hashed_password_and_default_role(): void
    {
        $response = $this->postJson('/api/register', $this->payload());

        $response->assertStatus(201)
            ->assertJsonPath('data.email', 'student@example.test')
            ->assertJsonPath('data.role', 'user');

        $user = User::where('email', 'student@example.test')->firstOrFail();
        $this->assertSame('user', $user->role);
        $this->assertSame('active', $user->status);
        $this->assertNotSame('Secret123', $user->password);
        $this->assertTrue(Hash::check('Secret123', $user->password));
        $this->assertStringStartsWith('$2y$', $user->password);
    }

    public function test_register_logs_the_new_user_in(): void
    {
        $this->postJson('/api/register', $this->payload())->assertStatus(201);

        $this->assertAuthenticated('web');
    }

    public function test_register_response_never_contains_the_password(): void
    {
        $response = $this->postJson('/api/register', $this->payload());

        $response->assertStatus(201);
        $this->assertStringNotContainsString('password', $response->getContent());
    }

    public function test_register_ignores_role_and_status_sent_by_the_client(): void
    {
        $this->postJson('/api/register', $this->payload([
            'role' => 'admin',
            'status' => 'blocked',
        ]))->assertStatus(201);

        $this->assertDatabaseHas('users', [
            'email' => 'student@example.test',
            'role' => 'user',
            'status' => 'active',
        ]);
    }

    public function test_register_rejects_a_duplicate_email_even_with_different_case(): void
    {
        $this->postJson('/api/register', $this->payload())->assertStatus(201);

        $this->postJson('/api/register', $this->payload(['email' => 'STUDENT@Example.Test']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_register_requires_name_email_and_password(): void
    {
        $this->postJson('/api/register', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'password']);
    }

    public function test_register_rejects_weak_passwords(): void
    {
        foreach (['abc', 'abcdefgh', '12345678'] as $weak) {
            $this->postJson('/api/register', $this->payload([
                'password' => $weak,
                'password_confirmation' => $weak,
            ]))->assertStatus(422)->assertJsonValidationErrors(['password']);
        }
    }

    public function test_register_rejects_a_password_confirmation_mismatch(): void
    {
        $this->postJson('/api/register', $this->payload(['password_confirmation' => 'Other1234']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_register_rejects_an_invalid_email(): void
    {
        $this->postJson('/api/register', $this->payload(['email' => 'not-an-email']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    // ---------------------------------------------------------------
    // Login (REQ-2, REQ-24, REQ-25, REQ-31, SEC-D)
    // ---------------------------------------------------------------

    public function test_login_succeeds_with_correct_credentials(): void
    {
        $user = $this->makeUser(['email' => 'login@example.test']);

        $this->postJson('/api/login', [
            'email' => 'login@example.test',
            'password' => 'Secret123',
        ])->assertStatus(200)
            ->assertJsonPath('data.email', 'login@example.test');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'login_success',
        ]);
    }

    public function test_login_fails_with_a_wrong_password(): void
    {
        $this->makeUser(['email' => 'login@example.test']);

        $this->postJson('/api/login', [
            'email' => 'login@example.test',
            'password' => 'WrongPass999',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_logs', ['action' => 'login_failed']);
    }

    public function test_login_gives_the_same_message_for_unknown_email_and_wrong_password(): void
    {
        $this->makeUser(['email' => 'login@example.test']);

        $wrongPassword = $this->postJson('/api/login', [
            'email' => 'login@example.test',
            'password' => 'WrongPass999',
        ]);

        $unknownEmail = $this->postJson('/api/login', [
            'email' => 'nobody@example.test',
            'password' => 'Secret123',
        ]);

        $wrongPassword->assertStatus(422);
        $unknownEmail->assertStatus(422);
        $this->assertSame($wrongPassword->json('message'), $unknownEmail->json('message'));
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_rejects_a_password_sent_as_an_array(): void
    {
        $this->postJson('/api/login', [
            'email' => 'login@example.test',
            'password' => ['a', 'b'],
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);
    }

    public function test_suspended_and_blocked_accounts_cannot_log_in(): void
    {
        foreach (['suspended', 'blocked'] as $status) {
            $user = $this->makeUser(['status' => $status]);

            $this->postJson('/api/login', [
                'email' => $user->email,
                'password' => 'Secret123',
            ])->assertStatus(403);

            $this->assertGuest('web');
        }
    }

    public function test_account_status_is_not_revealed_when_the_password_is_wrong(): void
    {
        $user = $this->makeUser(['status' => 'suspended']);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'WrongPass999',
        ])->assertStatus(422);
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = $this->makeUser(['email' => 'limit@example.test']);

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/login', [
                'email' => 'limit@example.test',
                'password' => 'WrongPass999',
            ])->assertStatus(422);
        }

        // The sixth attempt is blocked, even with the CORRECT password.
        $this->postJson('/api/login', [
            'email' => 'limit@example.test',
            'password' => 'Secret123',
        ])->assertStatus(429)->assertHeader('Retry-After');

        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_logs', ['action' => 'login_throttled']);
    }

    public function test_a_successful_login_resets_the_failed_attempt_counter(): void
    {
        $this->makeUser(['email' => 'reset@example.test']);

        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/login', [
                'email' => 'reset@example.test',
                'password' => 'WrongPass999',
            ])->assertStatus(422);
        }

        $this->postJson('/api/login', [
            'email' => 'reset@example.test',
            'password' => 'Secret123',
        ])->assertStatus(200);

        // Counter was cleared, so four more failures are allowed again.
        for ($i = 1; $i <= 4; $i++) {
            $this->postJson('/api/login', [
                'email' => 'reset@example.test',
                'password' => 'WrongPass999',
            ])->assertStatus(422);
        }
    }

    public function test_login_needs_a_request_from_the_frontend(): void
    {
        $user = $this->makeUser();

        // Remove the Origin/Referer headers: no session can be created.
        $this->flushHeaders();

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'Secret123',
        ])->assertStatus(419);
    }

    // ---------------------------------------------------------------
    // Current user and logout (REQ-3, REQ-31, REQ-32)
    // ---------------------------------------------------------------

    public function test_current_user_requires_login(): void
    {
        $this->getJson('/api/user')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_current_user_returns_the_logged_in_user_without_password(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->getJson('/api/user');

        $response->assertStatus(200)->assertJsonPath('data.email', $user->email);
        $this->assertStringNotContainsString('password', $response->getContent());
    }

    public function test_logout_requires_login(): void
    {
        $this->postJson('/api/logout')->assertStatus(401);
    }

    public function test_logout_ends_the_login_and_is_logged(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->postJson('/api/logout')->assertStatus(204);

        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'logout',
        ]);
    }
}
