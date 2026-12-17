<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 8, Task 3 (updated in Phase 9): creating advertisements (REQ-5, BR-1, REQ-27).
 */
class AdvertisementCreateTest extends TestCase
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

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'product',
            'title' => 'Used laptop for sale',
            'description' => 'Good condition, works perfectly, comes with the charger.',
            'price' => 25000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
        ], $overrides);
    }

    public function test_a_guest_cannot_create_an_ad(): void
    {
        $this->postJson('/api/advertisements', $this->payload(['title' => 'Guest attempt ad']))
            ->assertStatus(401);

        $this->assertDatabaseMissing('advertisements', ['title' => 'Guest attempt ad']);
    }

    public function test_a_user_can_create_a_product_ad(): void
    {
        $me = User::factory()->create();

        $response = $this->actingAs($me)->postJson('/api/advertisements', $this->payload())
            ->assertStatus(201)
            ->assertJsonPath('data.title', 'Used laptop for sale')
            ->assertJsonPath('data.type', 'product')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.price', '25000.00')
            ->assertJsonPath('data.seller.id', $me->id);

        $id = $response->json('data.id');

        $this->assertDatabaseHas('advertisements', [
            'id' => $id,
            'user_id' => $me->id,
            'status' => 'active',
        ]);

        // The new ad is visible to the public and in "my ads".
        $this->getJson('/api/advertisements/'.$id)->assertStatus(200);
        $ids = collect($this->actingAs($me)->getJson('/api/my/advertisements')->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($id));
    }

    public function test_the_owner_always_comes_from_the_login_not_from_the_request(): void
    {
        $me = User::factory()->create();
        $victim = User::factory()->create();

        $id = $this->actingAs($me)->postJson('/api/advertisements', $this->payload([
            'user_id' => $victim->id,
        ]))->assertStatus(201)->json('data.id');

        $this->assertDatabaseHas('advertisements', ['id' => $id, 'user_id' => $me->id]);
        $this->assertDatabaseMissing('advertisements', ['id' => $id, 'user_id' => $victim->id]);
    }

    public function test_status_and_removed_reason_cannot_be_set_by_the_client(): void
    {
        $id = $this->actingAs(User::factory()->create())->postJson('/api/advertisements', $this->payload([
            'status' => 'removed',
            'removed_reason' => 'sneaky',
        ]))->assertStatus(201)->json('data.id');

        $this->assertDatabaseHas('advertisements', [
            'id' => $id,
            'status' => 'active',
            'removed_reason' => null,
        ]);
    }

    public function test_creating_an_ad_is_logged(): void
    {
        $me = User::factory()->create();

        $id = $this->actingAs($me)->postJson('/api/advertisements', $this->payload())
            ->assertStatus(201)->json('data.id');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $me->id,
            'action' => 'advertisement_created',
            'subject_id' => $id,
        ]);
    }

    public function test_all_required_fields_must_be_present(): void
    {
        $this->actingAs(User::factory()->create())->postJson('/api/advertisements', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type', 'title', 'description', 'price', 'category_id', 'location_id']);
    }

    public function test_an_unknown_type_is_rejected(): void
    {
        // Phase 9: 'service' is now valid; anything else is still refused.
        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['type' => 'house']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    }

    public function test_a_product_must_use_a_product_category(): void
    {
        $serviceCategory = Category::query()->where('type', 'service')->value('id');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['category_id' => $serviceCategory]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    public function test_unknown_category_and_location_are_rejected(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload([
                'category_id' => 999999,
                'location_id' => 999999,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id', 'location_id']);
    }

    public function test_bad_prices_are_rejected(): void
    {
        $me = User::factory()->create();

        foreach (['-1', 'abc', '1.234', '99999999999', ['1']] as $price) {
            $this->actingAs($me)
                ->postJson('/api/advertisements', $this->payload(['price' => $price]))
                ->assertStatus(422)
                ->assertJsonValidationErrors(['price']);
        }
    }

    public function test_a_free_item_and_a_decimal_price_are_accepted(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['price' => 0]))
            ->assertStatus(201)->assertJsonPath('data.price', '0.00');

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['price' => '25000.50']))
            ->assertStatus(201)->assertJsonPath('data.price', '25000.50');
    }

    public function test_title_and_description_length_limits(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['title' => 'ab']))
            ->assertStatus(422)->assertJsonValidationErrors(['title']);

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['title' => str_repeat('a', 151)]))
            ->assertStatus(422)->assertJsonValidationErrors(['title']);

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['description' => 'too short']))
            ->assertStatus(422)->assertJsonValidationErrors(['description']);

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['description' => str_repeat('a', 5001)]))
            ->assertStatus(422)->assertJsonValidationErrors(['description']);
    }

    public function test_arrays_instead_of_text_give_422_not_a_server_error(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload([
                'title' => ['a', 'b'],
                'description' => ['x'],
                'category_id' => ['1'],
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'description', 'category_id']);
    }

    public function test_sql_in_the_title_is_stored_as_plain_text(): void
    {
        $title = "Robert'); DROP TABLE advertisements;--";

        $id = $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['title' => $title]))
            ->assertStatus(201)
            ->assertJsonPath('data.title', $title)
            ->json('data.id');

        // The text was treated as data, never as SQL (bound parameters).
        $this->assertTrue(Schema::hasTable('advertisements'));
        $this->assertSame($title, Advertisement::findOrFail($id)->title);
    }

    public function test_creating_ads_is_rate_limited(): void
    {
        $me = User::factory()->create();

        for ($i = 1; $i <= 20; $i++) {
            $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['title' => "Ad number {$i}"]))
                ->assertStatus(201);
        }

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload(['title' => 'Ad number 21']))
            ->assertStatus(429);
    }
}
