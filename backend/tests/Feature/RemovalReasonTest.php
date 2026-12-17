<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The owner must be told why an ad was removed (BR-5); nobody else sees it.
 */
class RemovalReasonTest extends TestCase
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

    public function test_the_owner_sees_the_removal_reason_in_my_ads(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->removed()->create(['user_id' => $owner->id, 'removed_reason' => 'Prohibited item']);

        $this->actingAs($owner)->getJson('/api/my/advertisements')
            ->assertStatus(200)
            ->assertJsonPath('data.0.status', 'removed')
            ->assertJsonPath('data.0.removed_reason', 'Prohibited item');
    }

    public function test_active_ads_never_carry_a_reason_key(): void
    {
        $owner = User::factory()->create();
        Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->getJson('/api/my/advertisements')
            ->assertJsonMissingPath('data.0.removed_reason');
    }

    public function test_the_public_list_and_detail_never_carry_a_reason_key(): void
    {
        $ad = Advertisement::factory()->create();

        $this->getJson('/api/advertisements')->assertJsonMissingPath('data.0.removed_reason');
        $this->getJson('/api/advertisements/'.$ad->id)->assertJsonMissingPath('data.removed_reason');
        $this->actingAs(User::factory()->create())->getJson('/api/advertisements/'.$ad->id)
            ->assertJsonMissingPath('data.removed_reason');
    }
}
