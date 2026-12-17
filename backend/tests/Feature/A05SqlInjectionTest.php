<?php

namespace Tests\Feature\Security;

use App\Models\Advertisement;
use App\Models\Conversation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 17, Task 2a: OWASP Top 10:2025 A05 "Injection", SQL injection part.
 *
 * Every test is an ATTACK; it passes when the attack FAILS.
 * Safety note: these tests run on your development database, so the payloads
 * are deliberately harmless (SELECT / OR 1=1 / UNION). A real attacker would
 * try DROP or UPDATE; the defence is the same (bound parameters), and we do
 * not want a failing test to damage your data.
 */
class A05SqlInjectionTest extends TestCase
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

    /** @return array<string, array{0: string}> */
    public static function sqlPayloads(): array
    {
        return [
            'classic OR 1=1' => ["' OR '1'='1"],
            'comment out the rest' => ["' OR 1=1 -- "],
            'double quotes' => ['" OR ""="'],
            'UNION steals users' => ["x' UNION SELECT email,password,1,1,1,1,1,1,1,1,1,1 FROM users -- "],
            'stacked statement' => ["'; SELECT SLEEP(5); -- "],
            'backslash' => ['\\'],
            'wildcards' => ['%'],
            'underscore wildcard' => ['_'],
        ];
    }

    // ---------------------------------------------------------------
    // Attack 1: injection through the search box
    // ---------------------------------------------------------------

    #[DataProvider('sqlPayloads')]
    public function test_attack_search_text_cannot_change_the_query(string $payload): void
    {
        $victim = User::factory()->create(['email' => 'sql.victim@example.com']);
        $ad = Advertisement::factory()->create(['title' => 'Zebra carpet for sale', 'description' => 'Plain description.']);
        $usersBefore = User::query()->count();

        $started = microtime(true);
        $response = $this->getJson('/api/advertisements?'.http_build_query(['q' => $payload]));

        $response->assertOk();                                      // no 500 error page, no SQL error text
        $response->assertDontSee($victim->email);                   // nothing from the users table
        $response->assertDontSee('SQLSTATE');                       // no database error leaked
        $this->assertLessThan(4, microtime(true) - $started, 'SLEEP must not have been executed.');
        $this->assertSame($usersBefore, User::query()->count());
        $this->assertTrue(Schema::hasTable('users'));

        // A payload that would turn the condition into "always true" must NOT return our unrelated ad.
        $titles = collect($response->json('data'))->pluck('title');
        $this->assertFalse($titles->contains('Zebra carpet for sale'), 'The payload matched an unrelated ad: injection or wildcard leak.');
    }

    public function test_defence_percent_and_underscore_are_searched_as_plain_characters(): void
    {
        Advertisement::factory()->create(['title' => '50% off winter coat']);
        Advertisement::factory()->create(['title' => 'Winter coat plain']);

        $titles = collect($this->getJson('/api/advertisements?'.http_build_query(['q' => '50%']))->assertOk()->json('data'))->pluck('title');

        $this->assertTrue($titles->contains('50% off winter coat'), 'A literal percent sign must be found.');
        $this->assertFalse($titles->contains('Winter coat plain'), 'The percent sign must not act as a wildcard.');
    }

    // ---------------------------------------------------------------
    // Attack 2: injection through filters and sorting (not just text)
    // ---------------------------------------------------------------

    /** @return array<string, array{0: array<string, string>}> */
    public static function badFilters(): array
    {
        return [
            'category_id' => [['category_id' => '1 OR 1=1']],
            'location_id' => [['location_id' => '1; SELECT 1']],
            'min_price' => [['min_price' => '0 OR 1=1']],
            'max_price' => [['max_price' => "5' --"]],
            'type' => [['type' => "product' OR '1'='1"]],
            'sort (ORDER BY injection)' => [['sort' => 'price; SELECT 1']],
            'sort column name' => [['sort' => 'password']],
            'page' => [['page' => '1 UNION SELECT 1']],
        ];
    }

    /** @param array<string, string> $query */
    #[DataProvider('badFilters')]
    public function test_attack_filter_values_are_rejected_before_reaching_sql(array $query): void
    {
        $this->getJson('/api/advertisements?'.http_build_query($query))->assertStatus(422);
    }

    public function test_attack_ids_in_the_url_must_be_numbers(): void
    {
        $this->getJson('/api/advertisements/1;SELECT%201')->assertNotFound();
        $this->getJson('/api/advertisements/1%20OR%201=1')->assertNotFound();
    }

    // ---------------------------------------------------------------
    // Attack 3: injection through login (the classic "admin' --")
    // ---------------------------------------------------------------

    public function test_attack_login_with_sql_in_the_email_and_password(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'real.admin@example.com']);

        $a = $this->postJson('/api/login', ['email' => "real.admin@example.com' --", 'password' => 'x']);
        $b = $this->postJson('/api/login', ['email' => 'real.admin@example.com', 'password' => "' OR '1'='1"]);

        $this->assertContains($a->getStatusCode(), [401, 422]);
        $this->assertContains($b->getStatusCode(), [401, 422]);
        $this->assertNotNull($admin->fresh());
    }

    // ---------------------------------------------------------------
    // Attack 4: SQL stored in data (second-order injection)
    // ---------------------------------------------------------------

    public function test_attack_sql_text_saved_in_an_ad_is_stored_and_returned_as_plain_text(): void
    {
        $user = User::factory()->create();
        $title = "Robert'); SELECT 1;-- title";

        $id = $this->actingAs($user)->postJson('/api/advertisements', [
            'type' => 'product',
            'title' => $title,
            'description' => "Description with ' quotes \" and ; semicolons -- and \\ backslash.",
            'price' => 1000,
            'category_id' => \App\Models\Category::query()->where('type', 'product')->value('id'),
            'location_id' => \App\Models\Location::query()->value('id'),
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('advertisements', ['id' => $id, 'title' => $title]);

        // And searching for it (second use of the stored text) still behaves.
        $this->getJson('/api/advertisements?'.http_build_query(['q' => "Robert');"]))->assertOk();
        $this->getJson('/api/advertisements/'.$id)->assertOk()->assertJsonPath('data.title', $title);
    }

    public function test_attack_sql_text_in_a_chat_message_is_stored_as_plain_text(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);
        $body = "x'); SELECT * FROM users; -- ' OR '1'='1";

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => $body])->assertCreated();

        $this->assertDatabaseHas('messages', ['body' => $body]);
        $this->assertSame(1, Conversation::query()->where('advertisement_id', $ad->id)->count());
    }
}
