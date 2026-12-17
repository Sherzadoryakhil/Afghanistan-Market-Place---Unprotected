<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 11: my profile (REQ-15, REQ-16, REQ-17, REQ-26, BR-3).
 */
class ProfileTest extends TestCase
{
    use DatabaseTransactions;

    private const OLD = 'OldPass123';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    private function passwordPayload(array $overrides = []): array
    {
        return array_merge([
            'current_password' => self::OLD,
            'password' => 'NewPass456',
            'password_confirmation' => 'NewPass456',
        ], $overrides);
    }

    // ---- view (REQ-15) ----

    public function test_a_user_sees_their_own_profile_without_secrets(): void
    {
        $me = User::factory()->create(['name' => 'Ali Ahmadi', 'phone' => '0700123456']);

        $this->actingAs($me)->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Ali Ahmadi')
            ->assertJsonPath('data.email', $me->email)
            ->assertJsonPath('data.phone', '0700123456')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
    }

    public function test_a_guest_cannot_see_a_profile(): void
    {
        $this->getJson('/api/profile')->assertStatus(401);
    }

    // ---- update (REQ-16) ----

    public function test_a_user_can_update_name_and_phone(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->putJson('/api/profile', ['name' => 'New Name', 'phone' => '+93 700 111 222'])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.phone', '+93 700 111 222');

        $this->assertDatabaseHas('users', ['id' => $me->id, 'name' => 'New Name', 'phone' => '+93 700 111 222']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $me->id, 'action' => 'profile_updated']);
    }

    public function test_the_phone_can_be_removed(): void
    {
        $me = User::factory()->create(['phone' => '0700123456']);

        $this->actingAs($me)->putJson('/api/profile', ['name' => 'Same Name', 'phone' => null])
            ->assertStatus(200)
            ->assertJsonPath('data.phone', null);
    }

    public function test_email_role_status_and_password_cannot_be_changed_here(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);
        $oldEmail = $me->email;
        $oldHash = $me->password;

        $this->actingAs($me)->putJson('/api/profile', [
            'name' => 'Fine Name',
            'email' => 'hacker@example.com',
            'role' => 'admin',
            'status' => 'active',
            'password' => 'Hacked123',
            'id' => 999999,
        ])->assertStatus(200);

        $fresh = $me->fresh();
        $this->assertSame($oldEmail, $fresh->email);
        $this->assertSame('user', $fresh->role);
        $this->assertSame($oldHash, $fresh->password);
        $this->assertSame($me->id, $fresh->id);
    }

    public function test_profile_input_is_validated(): void
    {
        $this->actingAs(User::factory()->create())->putJson('/api/profile', [])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);

        $this->actingAs(User::factory()->create())->putJson('/api/profile', ['name' => 'A', 'phone' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'phone']);
    }

    public function test_a_guest_and_a_suspended_user_cannot_update(): void
    {
        $this->putJson('/api/profile', ['name' => 'Guest Name'])->assertStatus(401);

        $this->actingAs(User::factory()->suspended()->create())
            ->putJson('/api/profile', ['name' => 'Suspended Name'])
            ->assertStatus(403);
    }

    // ---- change password (REQ-17) ----

    public function test_a_user_can_change_their_password(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload())
            ->assertStatus(204);

        $fresh = $me->fresh();
        $this->assertTrue(Hash::check('NewPass456', $fresh->password));
        $this->assertFalse(Hash::check(self::OLD, $fresh->password));
        // Stored as a hash, never as plain text.
        $this->assertNotSame('NewPass456', $fresh->password);

        $this->assertDatabaseHas('activity_logs', ['user_id' => $me->id, 'action' => 'password_changed']);
    }

    public function test_the_new_password_works_for_login(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload())->assertStatus(204);

        // A fresh visitor (no session) logs in with the new password.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $me->email, 'password' => 'NewPass456'])
            ->assertStatus(200);
    }

    public function test_a_wrong_current_password_is_refused(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);
        $hash = $me->password;

        $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload(['current_password' => 'WrongPass1']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['current_password']);

        $this->assertSame($hash, $me->fresh()->password);
        $this->assertDatabaseMissing('activity_logs', ['user_id' => $me->id, 'action' => 'password_changed']);
    }

    public function test_a_weak_or_unconfirmed_new_password_is_refused(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);

        foreach ([
            ['password' => 'short1', 'password_confirmation' => 'short1'],
            ['password' => 'onlyletters', 'password_confirmation' => 'onlyletters'],
            ['password' => 'NewPass456', 'password_confirmation' => 'Different789'],
            ['password' => self::OLD, 'password_confirmation' => self::OLD],
        ] as $bad) {
            $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload($bad))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['password']);
        }

        $this->assertTrue(Hash::check(self::OLD, $me->fresh()->password));
    }

    public function test_a_guest_and_a_suspended_user_cannot_change_a_password(): void
    {
        $this->putJson('/api/profile/password', $this->passwordPayload())->assertStatus(401);

        $suspended = User::factory()->suspended()->create(['password' => self::OLD]);
        $this->actingAs($suspended)->putJson('/api/profile/password', $this->passwordPayload())->assertStatus(403);
        $this->assertTrue(Hash::check(self::OLD, $suspended->fresh()->password));
    }

    public function test_password_guessing_is_rate_limited(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);

        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload(['current_password' => 'Guess'.$i.'abc']))
                ->assertStatus(422);
        }

        // The 6th attempt in the same minute is stopped before any checking.
        $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload())
            ->assertStatus(429);

        $this->assertTrue(Hash::check(self::OLD, $me->fresh()->password));
    }

    public function test_the_password_never_appears_in_the_activity_log(): void
    {
        $me = User::factory()->create(['password' => self::OLD]);

        $this->actingAs($me)->putJson('/api/profile/password', $this->passwordPayload())->assertStatus(204);

        $dump = json_encode(\App\Models\ActivityLog::where('user_id', $me->id)->get()->toArray());
        $this->assertStringNotContainsString('NewPass456', $dump);
        $this->assertStringNotContainsString(self::OLD, $dump);
    }
}
