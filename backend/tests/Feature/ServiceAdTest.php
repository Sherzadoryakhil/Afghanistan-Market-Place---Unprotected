<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Phase 9: service advertisements (REQ-9, REQ-10, REQ-11, BR-2).
 */
class ServiceAdTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'type' => 'service',
            'title' => 'Home laptop repair',
            'description' => 'I repair laptops at your home, same day.',
            'price' => 500,
            'category_id' => Category::query()->where('type', 'service')->value('id'),
            'location_id' => Location::query()->value('id'),
        ], $overrides);
    }

    private function serviceAd(User $owner, array $attributes = []): Advertisement
    {
        return Advertisement::factory()->service()->create(array_merge(['user_id' => $owner->id], $attributes));
    }

    // ---- create (REQ-9) ----

    public function test_a_user_can_create_a_service_ad_with_a_price(): void
    {
        $me = User::factory()->create();

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload())
            ->assertStatus(201)
            ->assertJsonPath('data.type', 'service')
            ->assertJsonPath('data.price', '500.00')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('advertisements', ['user_id' => $me->id, 'type' => 'service', 'title' => 'Home laptop repair']);
    }

    public function test_a_service_ad_may_have_no_price(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['price' => null]))
            ->assertStatus(201)
            ->assertJsonPath('data.price', null);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', array_diff_key($this->payload(), ['price' => 1]))
            ->assertStatus(201)
            ->assertJsonPath('data.price', null);
    }

    public function test_a_given_service_price_must_still_be_valid(): void
    {
        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['price' => -5]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['price' => 'cheap']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    public function test_a_product_still_needs_a_price(): void
    {
        $productCategory = Category::query()->where('type', 'product')->value('id');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload([
                'type' => 'product',
                'category_id' => $productCategory,
                'price' => null,
            ]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['price']);
    }

    public function test_a_service_must_use_a_service_category(): void
    {
        $productCategory = Category::query()->where('type', 'product')->value('id');

        $this->actingAs(User::factory()->create())
            ->postJson('/api/advertisements', $this->payload(['category_id' => $productCategory]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    public function test_the_owner_comes_from_the_login_for_services_too(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($me)->postJson('/api/advertisements', $this->payload([
            'user_id' => $other->id,
            'status' => 'sold',
        ]))->assertStatus(201);

        $this->assertDatabaseHas('advertisements', ['title' => 'Home laptop repair', 'user_id' => $me->id, 'status' => 'active']);
    }

    // ---- public reading ----

    public function test_service_ads_appear_in_the_public_list_and_detail(): void
    {
        $ad = $this->serviceAd(User::factory()->create(), ['title' => 'Plumber in Kabul', 'price' => null]);

        $this->getJson('/api/advertisements/'.$ad->id)
            ->assertStatus(200)
            ->assertJsonPath('data.type', 'service')
            ->assertJsonPath('data.price', null);

        // Newest first, so the ad we just made is on page 1.
        $titles = collect($this->getJson('/api/advertisements')->json('data'))->pluck('title')->all();
        $this->assertContains('Plumber in Kabul', $titles);
    }

    // ---- edit (REQ-10) ----

    public function test_the_owner_can_edit_a_service_ad_and_clear_its_price(): void
    {
        $owner = User::factory()->create();
        $ad = $this->serviceAd($owner, ['price' => 700]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, [
            'title' => 'Updated service title',
            'description' => 'Updated description with enough characters.',
            'price' => null,
            'category_id' => $ad->category_id,
            'location_id' => $ad->location_id,
        ])->assertStatus(200)
            ->assertJsonPath('data.title', 'Updated service title')
            ->assertJsonPath('data.price', null)
            ->assertJsonPath('data.type', 'service');
    }

    public function test_a_product_ad_cannot_lose_its_price_on_edit(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, [
            'title' => 'Updated product title',
            'description' => 'Updated description with enough characters.',
            'price' => null,
            'category_id' => $ad->category_id,
            'location_id' => $ad->location_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['price']);
    }

    public function test_a_service_edit_must_keep_a_service_category(): void
    {
        $owner = User::factory()->create();
        $ad = $this->serviceAd($owner);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, [
            'title' => 'Updated service title',
            'description' => 'Updated description with enough characters.',
            'price' => 100,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => $ad->location_id,
        ])->assertStatus(422)->assertJsonValidationErrors(['category_id']);
    }

    public function test_another_user_cannot_edit_or_delete_a_service_ad(): void
    {
        $ad = $this->serviceAd(User::factory()->create(), ['title' => 'Original service']);
        $attacker = User::factory()->create();

        $this->actingAs($attacker)->putJson('/api/advertisements/'.$ad->id, [
            'title' => 'Hijacked service', 'description' => 'Hijacked description text.',
            'price' => 1, 'category_id' => $ad->category_id, 'location_id' => $ad->location_id,
        ])->assertStatus(403);

        $this->actingAs($attacker)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(403);

        $this->assertDatabaseHas('advertisements', ['id' => $ad->id, 'title' => 'Original service', 'deleted_at' => null]);
    }

    // ---- delete (REQ-11) ----

    public function test_the_owner_can_delete_a_service_ad_with_a_soft_delete(): void
    {
        $owner = User::factory()->create();
        $ad = $this->serviceAd($owner);

        $this->actingAs($owner)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(204);

        $this->assertSoftDeleted($ad);
        $this->getJson('/api/advertisements/'.$ad->id)->assertStatus(404);
    }

    // ---- images (decision D-11: services may have pictures) ----

    public function test_the_owner_can_upload_an_image_to_a_service_ad(): void
    {
        $owner = User::factory()->create();
        $ad = $this->serviceAd($owner);

        $this->actingAs($owner)
            ->post('/api/advertisements/'.$ad->id.'/images', ['images' => [UploadedFile::fake()->image('work.jpg', 200, 200)]])
            ->assertStatus(201)
            ->assertJsonCount(1, 'data.images');
    }

    public function test_my_ads_lists_products_and_services_together(): void
    {
        $me = User::factory()->create();
        Advertisement::factory()->create(['user_id' => $me->id]);
        $this->serviceAd($me);
        $this->serviceAd(User::factory()->create());

        $this->actingAs($me)->getJson('/api/my/advertisements')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }
}
