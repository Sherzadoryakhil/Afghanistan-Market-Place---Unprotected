<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 8, Task 2: reading advertisements.
 */
class AdvertisementReadTest extends TestCase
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

    public function test_the_list_is_public_and_shows_only_active_and_sold_ads(): void
    {
        $active = Advertisement::factory()->create();
        $sold = Advertisement::factory()->sold()->create();
        $removed = Advertisement::factory()->removed()->create();
        $deleted = Advertisement::factory()->create();
        $deleted->delete(); // soft delete

        $ids = collect($this->getJson('/api/advertisements')->assertStatus(200)->json('data'))
            ->pluck('id');

        $this->assertTrue($ids->contains($active->id));
        $this->assertTrue($ids->contains($sold->id));
        $this->assertFalse($ids->contains($removed->id));
        $this->assertFalse($ids->contains($deleted->id));
    }

    public function test_the_list_is_paginated_twelve_per_page(): void
    {
        Advertisement::factory()->count(14)->create();

        $first = $this->getJson('/api/advertisements')->assertStatus(200);
        $first->assertJsonPath('meta.per_page', 12);
        $this->assertCount(12, $first->json('data'));
        $this->assertGreaterThanOrEqual(14, $first->json('meta.total'));

        $second = $this->getJson('/api/advertisements?page=2')->assertStatus(200);
        $this->assertGreaterThanOrEqual(2, count($second->json('data')));
    }

    public function test_the_list_rejects_an_invalid_page_number(): void
    {
        foreach (['abc', '0', '-3', '1.5'] as $page) {
            $this->getJson('/api/advertisements?page='.$page)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['page']);
        }
    }

    public function test_the_list_does_not_run_extra_queries_for_every_ad(): void
    {
        Advertisement::factory()->count(12)->create();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/advertisements')->assertStatus(200);

        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        // About 6 queries (count, ads, categories, locations, sellers, images),
        // not 50. If eager loading were removed this number would explode.
        $this->assertLessThanOrEqual(8, $queries, "The list ran {$queries} queries.");
    }

    public function test_the_public_never_sees_private_seller_data(): void
    {
        $seller = User::factory()->create([
            'name' => 'Visible Seller Name',
            'email' => 'private.owner@example.test',
            'phone' => '0799123456',
        ]);
        Advertisement::factory()->create(['user_id' => $seller->id]);

        $response = $this->getJson('/api/advertisements')->assertStatus(200);
        $body = $response->getContent();

        $this->assertStringContainsString('Visible Seller Name', $body);
        $this->assertStringNotContainsString('private.owner@example.test', $body);
        $this->assertStringNotContainsString('0799123456', $body);
        $this->assertStringNotContainsString('password', $body);
        $this->assertStringNotContainsString('remember_token', $body);
    }

    public function test_an_ad_can_be_viewed_by_a_guest(): void
    {
        $ad = Advertisement::factory()->create();

        $this->getJson('/api/advertisements/'.$ad->id)
            ->assertStatus(200)
            ->assertJsonPath('data.id', $ad->id)
            ->assertJsonPath('data.title', $ad->title)
            ->assertJsonPath('data.category.id', $ad->category_id)
            ->assertJsonPath('data.location.id', $ad->location_id)
            ->assertJsonPath('data.seller.id', $ad->user_id)
            ->assertJsonMissingPath('data.seller.email')
            ->assertJsonMissingPath('data.user_id');
    }

    public function test_a_sold_ad_can_still_be_viewed(): void
    {
        $ad = Advertisement::factory()->sold()->create();

        $this->getJson('/api/advertisements/'.$ad->id)
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'sold');
    }

    public function test_a_removed_ad_looks_like_it_does_not_exist(): void
    {
        $ad = Advertisement::factory()->removed()->create();

        $this->getJson('/api/advertisements/'.$ad->id)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found.');
    }

    public function test_a_deleted_ad_gives_404(): void
    {
        $ad = Advertisement::factory()->create();
        $ad->delete();

        $this->getJson('/api/advertisements/'.$ad->id)->assertStatus(404);
    }

    public function test_a_missing_ad_gives_404_without_leaking_internal_names(): void
    {
        $response = $this->getJson('/api/advertisements/999999999')
            ->assertStatus(404)
            ->assertJsonPath('message', 'Resource not found.');

        $this->assertStringNotContainsString('App\\Models', $response->getContent());
    }

    public function test_a_non_numeric_id_gives_404(): void
    {
        $this->getJson('/api/advertisements/abc')->assertStatus(404);
    }

    public function test_my_advertisements_requires_login(): void
    {
        $this->getJson('/api/my/advertisements')->assertStatus(401);
    }

    public function test_my_advertisements_shows_only_my_ads_including_removed_ones(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();

        $active = Advertisement::factory()->create(['user_id' => $me->id]);
        $removed = Advertisement::factory()->removed()->create(['user_id' => $me->id]);
        $deleted = Advertisement::factory()->create(['user_id' => $me->id]);
        $deleted->delete();
        $notMine = Advertisement::factory()->create(['user_id' => $other->id]);

        $ids = collect(
            $this->actingAs($me)->getJson('/api/my/advertisements')
                ->assertStatus(200)
                ->json('data')
        )->pluck('id');

        $this->assertTrue($ids->contains($active->id));
        $this->assertTrue($ids->contains($removed->id));
        $this->assertFalse($ids->contains($deleted->id));
        $this->assertFalse($ids->contains($notMine->id));
    }
}
