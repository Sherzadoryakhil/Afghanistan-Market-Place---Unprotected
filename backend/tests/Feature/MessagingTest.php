<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 12: messaging (REQ-18, REQ-19, REQ-20, BR-3, D-1).
 */
class MessagingTest extends TestCase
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

    /** A seller with one ad, and a buyer. */
    private function scene(): array
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        return [$seller, $buyer, $ad];
    }

    /** Buyer writes to the seller about the ad; returns the conversation. */
    private function contact(User $buyer, Advertisement $ad, string $text = 'Is it still available?'): Conversation
    {
        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => $text])
            ->assertStatus(201);

        return Conversation::query()
            ->where(['advertisement_id' => $ad->id, 'buyer_id' => $buyer->id])
            ->firstOrFail();
    }

    // ---- start a conversation (REQ-18, D-1) ----

    public function test_a_buyer_can_contact_the_seller_about_an_ad(): void
    {
        [$seller, $buyer, $ad] = $this->scene();

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Is it still available?'])
            ->assertStatus(201)
            ->assertJsonPath('data.body', 'Is it still available?')
            ->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.sender.id', $buyer->id);

        $this->assertDatabaseHas('conversations', [
            'advertisement_id' => $ad->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
        ]);
        $this->assertDatabaseHas('messages', ['sender_id' => $buyer->id, 'body' => 'Is it still available?', 'read_at' => null]);
        $this->assertNotNull(Conversation::query()->where('buyer_id', $buyer->id)->value('last_message_at'));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $buyer->id, 'action' => 'message_sent']);
    }

    public function test_writing_again_about_the_same_ad_reuses_the_conversation(): void
    {
        [, $buyer, $ad] = $this->scene();

        $this->contact($buyer, $ad, 'First message');
        $this->contact($buyer, $ad, 'Second message');

        $this->assertSame(1, Conversation::query()->where('buyer_id', $buyer->id)->count());
        $this->assertSame(2, Message::query()->where('sender_id', $buyer->id)->count());
    }

    public function test_nobody_can_message_their_own_ad(): void
    {
        [$seller, , $ad] = $this->scene();

        $this->actingAs($seller)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Hello me'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['advertisement']);

        $this->assertDatabaseMissing('conversations', ['advertisement_id' => $ad->id]);
    }

    public function test_a_guest_cannot_send_messages(): void
    {
        [, , $ad] = $this->scene();

        $this->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Hi'])->assertStatus(401);
        $this->getJson('/api/conversations')->assertStatus(401);
        $this->getJson('/api/conversations/1')->assertStatus(401);
        $this->postJson('/api/conversations/1/messages', ['body' => 'Hi'])->assertStatus(401);
    }

    public function test_a_suspended_user_cannot_send_messages(): void
    {
        [, , $ad] = $this->scene();

        $this->actingAs(User::factory()->suspended()->create())
            ->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Hi'])
            ->assertStatus(403);
    }

    public function test_removed_and_deleted_ads_cannot_be_contacted_but_sold_ads_can(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();

        $removed = Advertisement::factory()->removed()->create(['user_id' => $seller->id]);
        $deleted = Advertisement::factory()->create(['user_id' => $seller->id]);
        $deleted->delete();
        $sold = Advertisement::factory()->sold()->create(['user_id' => $seller->id]);

        $this->actingAs($buyer)->postJson("/api/advertisements/{$removed->id}/messages", ['body' => 'Hi'])->assertStatus(404);
        $this->actingAs($buyer)->postJson("/api/advertisements/{$deleted->id}/messages", ['body' => 'Hi'])->assertStatus(404);
        $this->actingAs($buyer)->postJson("/api/advertisements/{$sold->id}/messages", ['body' => 'Hi'])->assertStatus(201);
        $this->actingAs($buyer)->postJson('/api/advertisements/999999999/messages', ['body' => 'Hi'])->assertStatus(404);
    }

    public function test_the_message_text_is_validated(): void
    {
        [, $buyer, $ad] = $this->scene();

        foreach ([
            [],
            ['body' => ''],
            ['body' => '     '],
            ['body' => str_repeat('a', 2001)],
            ['body' => ['not', 'text']],
        ] as $bad) {
            $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", $bad)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['body']);
        }

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => str_repeat('a', 2000)])
            ->assertStatus(201);
    }

    public function test_the_client_cannot_choose_sender_buyer_seller_or_read_state(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $other = User::factory()->create();

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", [
            'body' => 'Honest message',
            'sender_id' => $other->id,
            'buyer_id' => $other->id,
            'seller_id' => $other->id,
            'conversation_id' => 999999,
            'read_at' => now()->toDateTimeString(),
        ])->assertStatus(201);

        $this->assertDatabaseHas('conversations', ['advertisement_id' => $ad->id, 'buyer_id' => $buyer->id, 'seller_id' => $seller->id]);
        $this->assertDatabaseHas('messages', ['body' => 'Honest message', 'sender_id' => $buyer->id, 'read_at' => null]);
    }

    public function test_html_and_sql_in_a_message_are_stored_and_returned_as_plain_text(): void
    {
        [, $buyer, $ad] = $this->scene();
        $text = "<script>alert(1)</script> ' OR 1=1; DROP TABLE messages; --";

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => $text])
            ->assertStatus(201)
            ->assertJsonPath('data.body', $text);

        $this->assertDatabaseHas('messages', ['body' => $text]);
    }

    public function test_sending_messages_is_rate_limited(): void
    {
        [, $buyer, $ad] = $this->scene();

        for ($i = 1; $i <= 30; $i++) {
            $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => "Message $i"])
                ->assertStatus(201);
        }

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Too many'])
            ->assertStatus(429);
    }

    // ---- inbox (REQ-19, REQ-20, BR-3) ----

    public function test_both_participants_see_the_conversation_and_strangers_do_not(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad);
        $stranger = User::factory()->create();

        $this->actingAs($buyer)->getJson('/api/conversations')
            ->assertStatus(200)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $conversation->id)
            ->assertJsonPath('data.0.my_role', 'buyer')
            ->assertJsonPath('data.0.other_user.name', $seller->name);

        $this->actingAs($seller)->getJson('/api/conversations')
            ->assertStatus(200)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.my_role', 'seller')
            ->assertJsonPath('data.0.other_user.name', $buyer->name);

        $this->actingAs($stranger)->getJson('/api/conversations')
            ->assertStatus(200)->assertJsonCount(0, 'data');
    }

    public function test_the_inbox_never_shows_the_other_persons_email_or_phone(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $this->contact($buyer, $ad);

        $json = $this->actingAs($buyer)->getJson('/api/conversations')->assertStatus(200)->getContent();

        $this->assertStringNotContainsString($seller->email, $json);
        $this->assertStringNotContainsString('"email"', $json);
        $this->assertStringNotContainsString('"phone"', $json);
        $this->assertStringNotContainsString('password', $json);
    }

    public function test_the_inbox_shows_unread_counts_and_the_last_message(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $this->contact($buyer, $ad, 'First');
        $this->contact($buyer, $ad, 'Second');

        $this->actingAs($seller)->getJson('/api/conversations')
            ->assertJsonPath('data.0.unread_count', 2)
            ->assertJsonPath('data.0.last_message.preview', 'Second')
            ->assertJsonPath('data.0.last_message.mine', false)
            ->assertJsonPath('data.0.advertisement.id', $ad->id);

        // My own messages are never "unread" for me.
        $this->actingAs($buyer)->getJson('/api/conversations')
            ->assertJsonPath('data.0.unread_count', 0)
            ->assertJsonPath('data.0.last_message.mine', true);
    }

    public function test_the_inbox_is_sorted_by_the_latest_message(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $adA = Advertisement::factory()->create(['user_id' => $seller->id]);
        $adB = Advertisement::factory()->create(['user_id' => $seller->id]);

        $a = $this->contact($buyer, $adA);
        $b = $this->contact($buyer, $adB);
        $a->forceFill(['last_message_at' => now()->subHour()])->save();
        $b->forceFill(['last_message_at' => now()->subDay()])->save();

        $ids = collect($this->actingAs($buyer)->getJson('/api/conversations')->json('data'))->pluck('id')->all();
        $this->assertSame([$a->id, $b->id], $ids);
    }

    public function test_a_conversation_about_a_deleted_ad_is_still_listed(): void
    {
        [, $buyer, $ad] = $this->scene();
        $this->contact($buyer, $ad);
        $ad->delete();

        $this->actingAs($buyer)->getJson('/api/conversations')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.advertisement.id', $ad->id);
    }

    // ---- reading a conversation (REQ-19, REQ-20) ----

    public function test_a_participant_can_read_the_messages_and_they_become_read(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad, 'Hello seller');

        $this->actingAs($seller)->getJson("/api/conversations/{$conversation->id}")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Hello seller')
            ->assertJsonPath('data.0.mine', false)
            ->assertJsonPath('conversation.id', $conversation->id)
            ->assertJsonPath('conversation.unread_count', 0);

        $this->assertNotNull(Message::query()->where('body', 'Hello seller')->value('read_at'));

        // The buyer reading their own message does not change anything,
        // and the seller's inbox now shows 0 unread.
        $this->actingAs($seller)->getJson('/api/conversations')->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_reading_does_not_mark_my_own_messages_as_read(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad, 'Mine');

        $this->actingAs($buyer)->getJson("/api/conversations/{$conversation->id}")->assertStatus(200);

        $this->assertNull(Message::query()->where('body', 'Mine')->value('read_at'));
    }

    public function test_messages_are_newest_first_and_paginated_at_30(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad, 'Message 1');

        for ($i = 2; $i <= 31; $i++) {
            $message = new Message(['body' => "Message $i"]);
            $message->conversation_id = $conversation->id;
            $message->sender_id = $buyer->id;
            $message->save();
        }

        $page1 = $this->actingAs($buyer)->getJson("/api/conversations/{$conversation->id}")
            ->assertStatus(200)->assertJsonCount(30, 'data');

        $this->assertSame('Message 31', $page1->json('data.0.body'));

        $this->actingAs($buyer)->getJson("/api/conversations/{$conversation->id}?page=2")
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.body', 'Message 1');
    }

    // ---- replying ----

    public function test_the_seller_can_reply_and_the_buyer_can_read_it(): void
    {
        [$seller, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad);

        $this->actingAs($seller)->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Yes, it is.'])
            ->assertStatus(201)
            ->assertJsonPath('data.mine', true)
            ->assertJsonPath('data.sender.id', $seller->id);

        $this->actingAs($buyer)->getJson("/api/conversations/{$conversation->id}")
            ->assertJsonPath('data.0.body', 'Yes, it is.')
            ->assertJsonPath('data.0.mine', false);

        $this->actingAs($buyer)->getJson('/api/conversations')->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_a_reply_validates_the_text(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad);

        $this->actingAs($buyer)->postJson("/api/conversations/{$conversation->id}/messages", [])
            ->assertStatus(422)->assertJsonValidationErrors(['body']);
    }

    // ---- strangers: REQ-20 ----

    public function test_a_stranger_cannot_read_someone_elses_conversation(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad, 'Private words');
        $stranger = User::factory()->create();

        // 404, the same answer as for a conversation that does not exist (D-13).
        $this->actingAs($stranger)->getJson("/api/conversations/{$conversation->id}")->assertStatus(404);
        $this->actingAs($stranger)->getJson('/api/conversations/999999999')->assertStatus(404);
    }

    public function test_a_stranger_cannot_write_into_someone_elses_conversation(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad);
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->postJson("/api/conversations/{$conversation->id}/messages", ['body' => 'Intruder'])
            ->assertStatus(404);

        $this->assertDatabaseMissing('messages', ['body' => 'Intruder']);
    }

    public function test_an_administrator_cannot_read_private_conversations_either(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad);

        $this->actingAs(User::factory()->admin()->create())
            ->getJson("/api/conversations/{$conversation->id}")
            ->assertStatus(404);
    }

    public function test_a_stranger_reading_does_not_mark_messages_as_read(): void
    {
        [, $buyer, $ad] = $this->scene();
        $conversation = $this->contact($buyer, $ad, 'Unread text');

        $this->actingAs(User::factory()->create())->getJson("/api/conversations/{$conversation->id}")->assertStatus(404);

        $this->assertNull(Message::query()->where('body', 'Unread text')->value('read_at'));
    }

    public function test_a_non_numeric_conversation_id_gives_404(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/conversations/abc')->assertStatus(404);
    }

    public function test_the_same_buyer_on_two_ads_of_one_seller_gets_two_conversations(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $adA = Advertisement::factory()->create(['user_id' => $seller->id]);
        $adB = Advertisement::factory()->create(['user_id' => $seller->id]);

        $this->contact($buyer, $adA);
        $this->contact($buyer, $adB);

        $this->assertSame(2, Conversation::query()->where('buyer_id', $buyer->id)->count());
    }
}
