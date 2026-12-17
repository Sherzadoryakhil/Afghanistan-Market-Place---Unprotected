<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 7, Task 2: the "active account" middleware (REQ-24, REQ-28).
 */
class ActiveAccountTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    public function test_an_active_user_can_use_protected_routes(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/user')
            ->assertStatus(200)
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_a_suspended_user_is_refused_and_logged_out(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->getJson('/api/user')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your account is suspended. Please contact an administrator.');

        $this->assertGuest('web');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'request_blocked_inactive_account',
        ]);
    }

    public function test_a_blocked_user_is_refused(): void
    {
        $user = User::factory()->blocked()->create();

        $this->actingAs($user)->getJson('/api/user')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your account is blocked. Please contact an administrator.');
    }

    public function test_status_is_checked_on_every_request_not_only_at_login(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/user')->assertStatus(200);

        // An administrator suspends the user while they are logged in.
        $user->forceFill(['status' => 'suspended'])->save();

        $this->getJson('/api/user')->assertStatus(403);
    }

    public function test_a_guest_still_gets_401_not_403(): void
    {
        // Authentication is checked first, then the account status.
        $this->getJson('/api/user')->assertStatus(401);
    }

    public function test_a_suspended_user_can_still_log_out(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->postJson('/api/logout')->assertStatus(204);
    }
}
