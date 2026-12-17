<?php

namespace Tests\Feature\Security;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 17, Task 1: OWASP Top 10:2025 A01 "Broken Access Control".
 *
 * Every test is an ATTACK written from the attacker's point of view. A test
 * passes when the attack FAILS (the server refuses it) and the data is
 * untouched. Attacks: IDOR on ads, IDOR on conversations, ownership takeover,
 * privilege escalation by mass assignment, forced browsing of admin routes,
 * and reading private data from public endpoints.
 */
class A01BrokenAccessControlTest extends TestCase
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

    /** A valid payload, so a refusal can only come from access control. */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'type' => 'product',
            'title' => 'Attack payload title',
            'description' => 'Attack payload description with enough characters.',
            'price' => 25000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
        ], $extra);
    }

    // ---------------------------------------------------------------
    // Attack 1: IDOR on advertisements (change the id in the URL)
    // ---------------------------------------------------------------

    public function test_attack_edit_someone_elses_ad_is_refused(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $victim->id, 'title' => 'Victim original title']);

        $this->actingAs($attacker)->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertForbidden();

        $this->assertDatabaseHas('advertisements', ['id' => $ad->id, 'title' => 'Victim original title']);
    }

    public function test_attack_delete_someone_elses_ad_is_refused(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $victim->id]);

        $this->actingAs($attacker)->deleteJson('/api/advertisements/'.$ad->id)->assertForbidden();

        $this->assertNotNull(Advertisement::query()->find($ad->id), 'The ad must still exist.');
    }

    public function test_attack_upload_a_picture_to_someone_elses_ad_is_refused(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $victim->id]);

        $this->actingAs($attacker)->postJson('/api/advertisements/'.$ad->id.'/images')->assertForbidden();
    }

    public function test_attack_a_guest_cannot_edit_or_delete_any_ad(): void
    {
        $ad = Advertisement::factory()->create();

        $this->putJson('/api/advertisements/'.$ad->id, $this->payload())->assertUnauthorized();
        $this->deleteJson('/api/advertisements/'.$ad->id)->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // Attack 2: ownership takeover (the client names the owner)
    // ---------------------------------------------------------------

    public function test_attack_create_an_ad_in_the_name_of_another_user(): void
    {
        $victim = User::factory()->create();
        $attacker = User::factory()->create();

        $id = $this->actingAs($attacker)
            ->postJson('/api/advertisements', $this->payload(['user_id' => $victim->id, 'status' => 'sold']))
            ->assertCreated()
            ->json('data.id');

        // The ad belongs to the logged-in user, and the status was not chosen by the client.
        $this->assertDatabaseHas('advertisements', ['id' => $id, 'user_id' => $attacker->id, 'status' => 'active']);
    }

    public function test_attack_move_my_ad_to_another_owner_or_change_its_type(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)
            ->putJson('/api/advertisements/'.$ad->id, $this->payload(['user_id' => $other->id, 'type' => 'service']))
            ->assertOk();

        $this->assertDatabaseHas('advertisements', ['id' => $ad->id, 'user_id' => $owner->id, 'type' => 'product']);
    }

    // ---------------------------------------------------------------
    // Attack 3: IDOR on conversations (read or write someone else's chat)
    // ---------------------------------------------------------------

    private function conversation(): array
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Private offer: 5000'])
            ->assertCreated();

        return [$seller, $buyer, Conversation::query()->where('advertisement_id', $ad->id)->firstOrFail()];
    }

    public function test_attack_read_a_conversation_you_are_not_part_of(): void
    {
        [, , $conversation] = $this->conversation();
        $stranger = User::factory()->create();

        // 404, not 403: a stranger cannot even learn that the conversation exists (D-13).
        $this->actingAs($stranger)->getJson('/api/conversations/'.$conversation->id)
            ->assertNotFound()
            ->assertDontSee('Private offer');
    }

    public function test_attack_write_into_a_conversation_you_are_not_part_of(): void
    {
        [, , $conversation] = $this->conversation();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->postJson('/api/conversations/'.$conversation->id.'/messages', ['body' => 'I am not part of this'])
            ->assertNotFound();

        $this->assertDatabaseMissing('messages', ['body' => 'I am not part of this']);
    }

    public function test_attack_the_conversation_list_never_contains_other_peoples_chats(): void
    {
        $this->conversation();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    // ---------------------------------------------------------------
    // Attack 4: privilege escalation (send role / status yourself)
    // ---------------------------------------------------------------

    public function test_attack_register_as_an_admin(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Mallory Attacker',
            'email' => 'mallory.attack@example.com',
            'password' => 'Passw0rdAttack1',
            'password_confirmation' => 'Passw0rdAttack1',
            'role' => 'admin',
            'status' => 'active',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'mallory.attack@example.com', 'role' => 'user']);
    }

    public function test_attack_promote_myself_through_the_profile_endpoint(): void
    {
        $user = User::factory()->create(['name' => 'Normal User']);

        $this->actingAs($user)->putJson('/api/profile', [
            'name' => 'Normal User',
            'role' => 'admin',
            'status' => 'active',
            'email' => 'taken.over@example.com',
        ])->assertOk();

        $this->assertDatabaseHas('users', ['id' => $user->id, 'role' => 'user', 'email' => $user->email]);
    }

    // ---------------------------------------------------------------
    // Attack 5: forced browsing of admin routes
    // ---------------------------------------------------------------

    /** @return array<string, array{0: string, 1: string}> */
    public static function adminRoutes(): array
    {
        return [
            'stats' => ['GET', '/api/admin/stats'],
            'users list' => ['GET', '/api/admin/users'],
            'user detail' => ['GET', '/api/admin/users/{user}'],
            'change user status' => ['PATCH', '/api/admin/users/{user}/status'],
            'ads list' => ['GET', '/api/admin/advertisements'],
            'remove ad' => ['POST', '/api/admin/advertisements/{ad}/remove'],
            'restore ad' => ['POST', '/api/admin/advertisements/{ad}/restore'],
            'activity log' => ['GET', '/api/admin/activity-logs'],
        ];
    }

    /** Real ids are used, so a 404 cannot hide a missing access check. */
    private function realUrl(string $url): string
    {
        return str_replace(
            ['{user}', '{ad}'],
            [User::factory()->create()->id, Advertisement::factory()->create()->id],
            $url
        );
    }

    #[DataProvider('adminRoutes')]
    public function test_attack_a_normal_user_cannot_reach_admin_routes(string $method, string $url): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->json($method, $this->realUrl($url))->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_attack_a_guest_cannot_reach_admin_routes(string $method, string $url): void
    {
        $this->json($method, $this->realUrl($url))->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // Attack 6: reading private data from public endpoints
    // ---------------------------------------------------------------

    public function test_attack_the_public_ad_page_does_not_leak_seller_contact_data(): void
    {
        $seller = User::factory()->create(['email' => 'seller.private@example.com', 'phone' => '0700123456']);
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        $this->getJson('/api/advertisements/'.$ad->id)
            ->assertOk()
            ->assertJsonMissingPath('data.seller.email')
            ->assertJsonMissingPath('data.seller.phone')
            ->assertDontSee('seller.private@example.com')
            ->assertDontSee('0700123456');
    }

    public function test_attack_a_removed_ad_cannot_be_viewed_by_guessing_its_id(): void
    {
        $ad = Advertisement::factory()->removed()->create();

        $this->getJson('/api/advertisements/'.$ad->id)->assertNotFound();

        $this->actingAs(User::factory()->create())->getJson('/api/advertisements/'.$ad->id)->assertNotFound();
    }

    public function test_attack_ids_that_are_not_numbers_never_reach_the_controller(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/advertisements/1%20OR%201=1')->assertNotFound();
        $this->actingAs($user)->getJson('/api/conversations/abc')->assertNotFound();
    }
}
