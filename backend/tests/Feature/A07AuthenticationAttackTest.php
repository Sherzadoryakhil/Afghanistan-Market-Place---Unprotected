<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 17, Task 3a: OWASP Top 10:2025 A07 "Authentication Failures".
 *
 * Attacks: password guessing (brute force), finding out which emails are
 * registered (user enumeration), logging in to a blocked account, weak
 * passwords, guessing the "current password" on the change-password form,
 * and a stolen session that survives a password change.
 * A test passes when the attack FAILS.
 */
class A07AuthenticationAttackTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'password'; // the shared UserFactory password

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    // ---------------------------------------------------------------
    // Attack 1: brute force (guess passwords one after another)
    // ---------------------------------------------------------------

    public function test_attack_brute_force_is_locked_out_even_with_the_right_password(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-guess-'.$i])
                ->assertStatus(422);
        }

        // The 6th try uses the CORRECT password and is still refused: the attacker
        // cannot tell whether a guess was right, and the real owner waits one minute.
        $this->postJson('/api/login', ['email' => $user->email, 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertHeader('Retry-After');

        $this->assertDatabaseHas('activity_logs', ['action' => 'login_throttled']);
    }

    public function test_attack_the_lockout_of_one_email_does_not_lock_everybody(): void
    {
        $victim = User::factory()->create();
        $other = User::factory()->create();

        for ($i = 1; $i <= 6; $i++) {
            $this->postJson('/api/login', ['email' => $victim->email, 'password' => 'wrong-guess-'.$i]);
        }

        $this->postJson('/api/login', ['email' => $other->email, 'password' => self::PASSWORD])->assertOk();
    }

    // ---------------------------------------------------------------
    // Attack 2: user enumeration (which emails exist?)
    // ---------------------------------------------------------------

    public function test_attack_login_answers_are_identical_for_unknown_email_and_wrong_password(): void
    {
        $user = User::factory()->create();

        $wrongPassword = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'not-the-password']);
        $unknownEmail = $this->postJson('/api/login', ['email' => 'nobody.here@example.com', 'password' => 'not-the-password']);

        $this->assertSame($wrongPassword->getStatusCode(), $unknownEmail->getStatusCode());
        $this->assertSame($wrongPassword->json(), $unknownEmail->json(), 'The two answers must be word for word the same.');
    }

    public function test_attack_a_blocked_account_status_is_not_revealed_without_the_password(): void
    {
        $blocked = User::factory()->blocked()->create();

        // Wrong password: same answer as for any other account (status stays secret).
        $this->postJson('/api/login', ['email' => $blocked->email, 'password' => 'wrong'])->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Attack 3: login to a suspended or blocked account
    // ---------------------------------------------------------------

    public function test_attack_blocked_and_suspended_accounts_cannot_log_in_with_the_right_password(): void
    {
        foreach ([User::factory()->blocked()->create(), User::factory()->suspended()->create()] as $user) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertForbidden();
            $this->getJson('/api/user')->assertUnauthorized();
        }
    }

    // ---------------------------------------------------------------
    // Attack 4: weak passwords at registration
    // ---------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function weakPasswords(): array
    {
        return [
            'too short' => ['Ab1'],
            'only digits' => ['12345678'],
            'only letters' => ['abcdefgh'],
            'empty' => [''],
        ];
    }

    #[DataProvider('weakPasswords')]
    public function test_attack_weak_passwords_are_refused(string $password): void
    {
        $this->postJson('/api/register', [
            'name' => 'Weak Password',
            'email' => 'weak.'.Str::random(8).'@example.com',
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertStatus(422)->assertJsonValidationErrors('password');
    }

    // ---------------------------------------------------------------
    // Attack 5: guessing the "current password" on the change form
    // (for someone who borrowed an open browser)
    // ---------------------------------------------------------------

    public function test_attack_current_password_guessing_is_slowed_down(): void
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($user)->putJson('/api/profile/password', [
                'current_password' => 'guess-'.$i,
                'password' => 'BrandNew123',
                'password_confirmation' => 'BrandNew123',
            ])->assertStatus(422);
        }

        $this->actingAs($user)->putJson('/api/profile/password', [
            'current_password' => self::PASSWORD,
            'password' => 'BrandNew123',
            'password_confirmation' => 'BrandNew123',
        ])->assertStatus(429);
    }

    // ---------------------------------------------------------------
    // Attack 6: a stolen session that survives a password change
    // ---------------------------------------------------------------

    /**
     * Story: a thief copied the session cookie of a logged-in user. The user
     * notices and changes the password. The thief's cookie must die at once.
     * We cannot copy a real cookie inside a test, so we plant a session row of
     * the same user in the sessions table (what a second browser would create)
     * and check that changing the password removes it, and only it.
     */
    public function test_attack_other_sessions_are_logged_out_when_the_password_changes(): void
    {
        if (! Schema::hasTable(config('session.table', 'sessions'))) {
            $this->markTestSkipped('No sessions table; run php artisan migrate.');
        }

        $user = User::factory()->create();
        $bystander = User::factory()->create();
        $stolen = 'stolen-'.Str::random(30);
        $innocent = 'innocent-'.Str::random(30);

        foreach ([[$stolen, $user->id], [$innocent, $bystander->id]] as [$id, $owner]) {
            DB::table('sessions')->insert([
                'id' => $id,
                'user_id' => $owner,
                'ip_address' => '203.0.113.9',
                'user_agent' => 'test',
                'payload' => base64_encode('x'),
                'last_activity' => time(),
            ]);
        }

        $this->actingAs($user)->putJson('/api/profile/password', [
            'current_password' => self::PASSWORD,
            'password' => 'BrandNew123',
            'password_confirmation' => 'BrandNew123',
        ])->assertNoContent();

        $this->assertDatabaseMissing('sessions', ['id' => $stolen]);          // the thief is logged out
        $this->assertDatabaseHas('sessions', ['id' => $innocent]);            // other people are not touched
    }
}
