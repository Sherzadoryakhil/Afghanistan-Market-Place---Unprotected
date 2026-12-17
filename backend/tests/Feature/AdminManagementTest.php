<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 13: the admin panel (REQ-21, REQ-22, REQ-23, REQ-24, BR-4, BR-5).
 */
class AdminManagementTest extends TestCase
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

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    // ---- who may enter ----

    public function test_only_an_active_administrator_may_use_the_admin_routes(): void
    {
        $target = User::factory()->create();
        $ad = Advertisement::factory()->create();

        $requests = [
            ['GET', '/api/admin/users', []],
            ['GET', "/api/admin/users/{$target->id}", []],
            ['PATCH', "/api/admin/users/{$target->id}/status", ['status' => 'blocked']],
            ['GET', '/api/admin/advertisements', []],
            ['POST', "/api/admin/advertisements/{$ad->id}/remove", ['reason' => 'Not allowed here']],
            ['POST', "/api/admin/advertisements/{$ad->id}/restore", []],
            ['GET', '/api/admin/activity-logs', []],
        ];

        foreach ($requests as [$method, $uri, $body]) {
            // actingAs() stays active on the app, so forget it before the guest request.
            $this->app['auth']->forgetGuards();
            $this->json($method, $uri, $body)->assertStatus(401);
            $this->actingAs(User::factory()->create())->json($method, $uri, $body)->assertStatus(403);
            $this->actingAs(User::factory()->admin()->suspended()->create())->json($method, $uri, $body)->assertStatus(403);
        }

        // Nothing changed.
        $this->assertSame('active', $target->fresh()->status);
        $this->assertSame('active', $ad->fresh()->status);
    }

    // ---- users (REQ-21) ----

    public function test_an_admin_lists_users_with_the_fields_an_admin_needs(): void
    {
        $user = User::factory()->create(['name' => 'Zxqname Person']);

        $this->actingAs($this->admin())->getJson('/api/admin/users?q=Zxqname')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.email', $user->email)
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.role', 'user')
            ->assertJsonMissingPath('data.0.password');
    }

    public function test_the_user_list_can_be_filtered(): void
    {
        $suspended = User::factory()->suspended()->create(['name' => 'Zxqfilter Sus']);
        User::factory()->create(['name' => 'Zxqfilter Act']);
        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/api/admin/users?q=Zxqfilter&status=suspended')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $suspended->id);

        $this->actingAs($admin)->getJson('/api/admin/users?role=admin')
            ->assertStatus(200)
            ->assertJsonPath('data.0.role', 'admin');

        $this->actingAs($admin)->getJson('/api/admin/users?status=banned')->assertStatus(422);
        $this->actingAs($admin)->getJson('/api/admin/users?role=root')->assertStatus(422);
    }

    public function test_user_search_treats_percent_as_a_plain_character(): void
    {
        User::factory()->create(['name' => 'Zxqpct 100% Real']);
        User::factory()->create(['name' => 'Zxqpct 1000 Real']);

        $this->actingAs($this->admin())->getJson('/api/admin/users?'.http_build_query(['q' => 'Zxqpct 100%']))
            ->assertJsonCount(1, 'data');
    }

    public function test_an_admin_can_view_one_user_and_unknown_ids_give_404(): void
    {
        $user = User::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->getJson("/api/admin/users/{$user->id}")->assertStatus(200)->assertJsonPath('data.id', $user->id);
        $this->actingAs($admin)->getJson('/api/admin/users/999999999')->assertStatus(404);
        $this->actingAs($admin)->getJson('/api/admin/users/abc')->assertStatus(404);
    }

    // ---- block / suspend (REQ-24) ----

    public function test_an_admin_can_suspend_block_and_reactivate_a_user(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['password' => 'UserPass123']);

        foreach (['suspended', 'blocked', 'active'] as $status) {
            $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/status", ['status' => $status])
                ->assertStatus(200)
                ->assertJsonPath('data.status', $status);

            $this->assertSame($status, $user->fresh()->status);
        }

        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'admin_user_suspended', 'subject_id' => $user->id]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'admin_user_blocked', 'subject_id' => $user->id]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'admin_user_activated', 'subject_id' => $user->id]);
    }

    public function test_a_suspended_user_can_no_longer_log_in_until_reactivated(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create(['password' => 'UserPass123']);

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/status", ['status' => 'suspended'])->assertStatus(200);

        $this->app['auth']->forgetGuards();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'UserPass123'])->assertStatus(403);

        // The in-memory $user still says "active", so a plain save() would write
        // nothing. Update the database row directly (an administrator reactivating).
        User::query()->whereKey($user->id)->update(['status' => 'active']);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'UserPass123'])->assertStatus(200);
    }

    public function test_an_admin_cannot_change_their_own_status(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$admin->id}/status", ['status' => 'blocked'])
            ->assertStatus(403);

        $this->assertSame('active', $admin->fresh()->status);
    }

    public function test_an_admin_cannot_change_another_admins_status(): void
    {
        $other = User::factory()->admin()->create();

        $this->actingAs($this->admin())->patchJson("/api/admin/users/{$other->id}/status", ['status' => 'blocked'])
            ->assertStatus(403);

        $this->assertSame('active', $other->fresh()->status);
    }

    public function test_the_status_value_is_validated_and_role_cannot_be_changed(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();

        foreach ([[], ['status' => 'banned'], ['status' => ['active']], ['status' => '']] as $bad) {
            $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/status", $bad)
                ->assertStatus(422)->assertJsonValidationErrors(['status']);
        }

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/status", ['status' => 'suspended', 'role' => 'admin'])
            ->assertStatus(200);

        $this->assertSame('user', $user->fresh()->role);
    }

    public function test_setting_the_same_status_changes_and_logs_nothing(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $before = ActivityLog::count();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$user->id}/status", ['status' => 'active'])->assertStatus(200);

        $this->assertSame($before, ActivityLog::count());
    }

    // ---- ads (REQ-22, REQ-23, BR-5) ----

    public function test_an_admin_sees_all_ads_including_removed_ones_and_the_owner(): void
    {
        $owner = User::factory()->create();
        $removed = Advertisement::factory()->removed()->create(['user_id' => $owner->id, 'title' => 'Zxqad removed ad']);
        Advertisement::factory()->create(['user_id' => $owner->id, 'title' => 'Zxqad active ad']);

        $admin = $this->admin();

        $this->actingAs($admin)->getJson('/api/admin/advertisements?q=Zxqad')->assertJsonCount(2, 'data');

        $this->actingAs($admin)->getJson('/api/admin/advertisements?q=Zxqad&status=removed')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $removed->id)
            ->assertJsonPath('data.0.status', 'removed')
            ->assertJsonPath('data.0.owner.email', $owner->email)
            ->assertJsonPath('data.0.removed_reason', $removed->removed_reason);

        $this->actingAs($admin)->getJson('/api/admin/advertisements?status=oops')->assertStatus(422);
    }

    public function test_an_admin_can_remove_an_ad_and_the_public_cannot_see_it_any_more(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/remove", ['reason' => 'Prohibited item'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'removed')
            ->assertJsonPath('data.removed_reason', 'Prohibited item');

        $this->assertDatabaseHas('advertisements', ['id' => $ad->id, 'status' => 'removed', 'removed_reason' => 'Prohibited item', 'deleted_at' => null]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'admin_ad_removed', 'subject_id' => $ad->id]);

        // The public cannot see it ...
        $this->getJson("/api/advertisements/{$ad->id}")->assertStatus(404);
        // ... the owner sees status and reason ...
        $this->actingAs($owner)->getJson('/api/my/advertisements')
            ->assertJsonPath('data.0.status', 'removed');
        // ... and cannot bring it back by editing.
        $this->actingAs($owner)->putJson("/api/advertisements/{$ad->id}", [
            'title' => 'Trying again', 'description' => 'Trying to edit a removed ad.',
            'price' => 100, 'category_id' => $ad->category_id, 'location_id' => $ad->location_id,
        ])->assertStatus(403);
    }

    public function test_a_removal_needs_a_reason(): void
    {
        $ad = Advertisement::factory()->create();
        $admin = $this->admin();

        foreach ([[], ['reason' => ''], ['reason' => 'no'], ['reason' => str_repeat('a', 256)], ['reason' => ['x']]] as $bad) {
            $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/remove", $bad)
                ->assertStatus(422)->assertJsonValidationErrors(['reason']);
        }

        $this->assertSame('active', $ad->fresh()->status);
    }

    public function test_removing_twice_or_restoring_an_active_ad_is_refused(): void
    {
        $admin = $this->admin();
        $ad = Advertisement::factory()->create();

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/restore")
            ->assertStatus(422)->assertJsonValidationErrors(['advertisement']);

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/remove", ['reason' => 'First removal'])->assertStatus(200);
        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/remove", ['reason' => 'Second removal'])
            ->assertStatus(422)->assertJsonValidationErrors(['advertisement']);
    }

    public function test_an_admin_can_restore_a_removed_ad(): void
    {
        $ad = Advertisement::factory()->removed()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/restore")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.removed_reason', null);

        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'admin_ad_restored', 'subject_id' => $ad->id]);
        $this->getJson("/api/advertisements/{$ad->id}")->assertStatus(200);
    }

    public function test_moderating_a_deleted_or_unknown_ad_gives_404(): void
    {
        $admin = $this->admin();
        $deleted = Advertisement::factory()->create();
        $deleted->delete();

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$deleted->id}/remove", ['reason' => 'Some reason'])->assertStatus(404);
        $this->actingAs($admin)->postJson('/api/admin/advertisements/999999999/remove', ['reason' => 'Some reason'])->assertStatus(404);
    }

    // ---- activity log ----

    public function test_an_admin_can_read_and_filter_the_activity_log(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $ad = Advertisement::factory()->create();

        $this->actingAs($admin)->postJson("/api/admin/advertisements/{$ad->id}/remove", ['reason' => 'Log test removal'])->assertStatus(200);

        $this->actingAs($admin)->getJson('/api/admin/activity-logs?action=admin_ad_removed&user_id='.$admin->id)
            ->assertStatus(200)
            ->assertJsonPath('data.0.action', 'admin_ad_removed')
            ->assertJsonPath('data.0.user.id', $admin->id)
            ->assertJsonPath('data.0.user.name', $admin->name)
            ->assertJsonPath('data.0.subject_id', $ad->id)
            ->assertJsonPath('meta.per_page', 50);

        $this->actingAs($admin)->getJson('/api/admin/activity-logs?user_id='.$user->id)
            ->assertJsonCount(0, 'data');

        $this->actingAs($admin)->getJson('/api/admin/activity-logs?user_id=abc')->assertStatus(422);
    }

    public function test_there_is_no_route_to_change_or_delete_log_rows(): void
    {
        $admin = $this->admin();
        $log = ActivityLog::create(['user_id' => $admin->id, 'action' => 'test_row', 'ip_address' => '127.0.0.1']);

        // These URLs do not exist at all, so the answer is 404.
        $this->actingAs($admin)->deleteJson("/api/admin/activity-logs/{$log->id}")->assertStatus(404);
        $this->actingAs($admin)->putJson("/api/admin/activity-logs/{$log->id}", [])->assertStatus(404);
        $this->assertDatabaseHas('activity_logs', ['id' => $log->id]);
    }
}
