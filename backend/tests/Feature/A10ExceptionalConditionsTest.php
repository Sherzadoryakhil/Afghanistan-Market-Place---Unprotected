<?php

namespace Tests\Feature\Security;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Location;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 17, Task 5b: OWASP Top 10:2025 A10 "Mishandling of Exceptional Conditions".
 * What happens when input is strange, huge, or something fails halfway?
 * Good: a clean 4xx answer, no partial data, no internal details.
 * Bad: a 500, half-finished records, or "failing open" (letting someone in).
 */
class A10ExceptionalConditionsTest extends TestCase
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

    private function raw(string $method, string $uri, string $body): \Illuminate\Testing\TestResponse
    {
        return $this->call($method, $uri, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_REFERER' => 'http://localhost:5173/',
        ], $body);
    }

    // ---------------------------------------------------------------
    // Strange input never causes a server error
    // ---------------------------------------------------------------

    public function test_attack_broken_and_hostile_json_bodies_never_cause_a_500(): void
    {
        foreach (['{bad json', '', 'null', '[]', str_repeat('[', 3000), '{"email": {"a": {"b": {"c": 1}}}}'] as $body) {
            $status = $this->raw('POST', '/api/login', $body)->getStatusCode();

            $this->assertLessThan(500, $status, 'Body caused a server error: '.substr($body, 0, 30));
        }
    }

    public function test_attack_huge_and_null_byte_search_values_are_answered_cleanly(): void
    {
        $this->getJson('/api/advertisements?'.http_build_query(['q' => str_repeat('a', 100000)]))->assertStatus(422);

        $status = $this->getJson('/api/advertisements?'.http_build_query(['q' => "abc\0def"]))->getStatusCode();
        $this->assertLessThan(500, $status);
    }

    public function test_attack_a_huge_title_is_refused_not_crashed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/advertisements', [
            'type' => 'product',
            'title' => str_repeat('A', 100000),
            'description' => str_repeat('B', 200000),
            'price' => 1000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
        ])->assertStatus(422);
    }

    public function test_afghan_languages_and_emoji_survive_a_round_trip(): void
    {
        $user = User::factory()->create();
        $title = 'قالین دست‌باف افغانی پښتو 😀';

        $id = $this->actingAs($user)->postJson('/api/advertisements', [
            'type' => 'product',
            'title' => $title,
            'description' => 'توضیحات به زبان دری، پښتو معلومات، and English together.',
            'price' => 15000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
        ])->assertCreated()->json('data.id');

        $this->getJson('/api/advertisements/'.$id)->assertOk()->assertJsonPath('data.title', $title);
    }

    public function test_attack_a_wrong_http_method_gives_a_plain_405_without_hints(): void
    {
        $response = $this->getJson('/api/login')->assertStatus(405);

        $this->assertSame('Method not allowed.', $response->json('message'));
        $this->assertStringNotContainsString('Supported methods', $response->getContent());
        $this->assertStringNotContainsString('route', $response->getContent());
    }

    // ---------------------------------------------------------------
    // Something fails halfway: no half-finished data (atomicity)
    // ---------------------------------------------------------------

    public function test_attack_a_failure_while_saving_the_first_message_leaves_no_empty_conversation(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        // Simulate the database failing at the moment the message is saved.
        Message::creating(function () {
            throw new \RuntimeException('simulated failure');
        });

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'Hello?'])->assertStatus(500);

        $this->assertSame(
            0,
            Conversation::query()->where('advertisement_id', $ad->id)->count(),
            'A conversation without any message was left behind: the two writes must succeed or fail together.'
        );
    }

    // ---------------------------------------------------------------
    // Failing closed: when in doubt, deny
    // ---------------------------------------------------------------

    public function test_a_user_whose_status_is_not_active_is_denied_on_every_request(): void
    {
        foreach ([User::factory()->suspended()->create(), User::factory()->blocked()->create()] as $user) {
            $this->actingAs($user)->getJson('/api/profile')->assertForbidden();
            $this->actingAs($user)->getJson('/api/conversations')->assertForbidden();
        }
    }
}
