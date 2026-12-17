<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 8, Task 4: editing and deleting ads, and the ownership policy
 * (REQ-6, REQ-7, BR-2, REQ-28).
 */
class AdvertisementOwnershipTest extends TestCase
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
            'title' => 'Updated title for the ad',
            'description' => 'Updated description with enough characters.',
            'price' => 30000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
        ], $overrides);
    }

    // ---------------------------------------------------------------
    // Update (PUT)
    // ---------------------------------------------------------------

    public function test_the_owner_can_edit_their_ad(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertStatus(200)
            ->assertJsonPath('data.title', 'Updated title for the ad')
            ->assertJsonPath('data.price', '30000.00');

        $this->assertDatabaseHas('advertisements', [
            'id' => $ad->id,
            'title' => 'Updated title for the ad',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $owner->id,
            'action' => 'advertisement_updated',
            'subject_id' => $ad->id,
        ]);
    }

    public function test_another_user_cannot_edit_the_ad(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id, 'title' => 'Original title here']);

        // The classic IDOR attempt: same URL pattern, someone else's id.
        $this->actingAs($attacker)->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertStatus(403);

        $this->assertDatabaseHas('advertisements', [
            'id' => $ad->id,
            'user_id' => $owner->id,
            'title' => 'Original title here',
        ]);
    }

    public function test_a_non_owner_gets_403_even_when_the_data_is_invalid(): void
    {
        $ad = Advertisement::factory()->create();

        // Ownership is checked before validation: no 422 hints for outsiders.
        $this->actingAs(User::factory()->create())
            ->putJson('/api/advertisements/'.$ad->id, [])
            ->assertStatus(403);
    }

    public function test_an_administrator_cannot_edit_other_peoples_ads(): void
    {
        $ad = Advertisement::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertStatus(403);
    }

    public function test_a_guest_cannot_edit_an_ad(): void
    {
        $ad = Advertisement::factory()->create();

        $this->putJson('/api/advertisements/'.$ad->id, $this->payload())->assertStatus(401);
    }

    public function test_the_owner_cannot_edit_an_ad_removed_by_an_administrator(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->removed()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertStatus(403);
    }

    public function test_a_suspended_owner_cannot_edit(): void
    {
        $owner = User::factory()->suspended()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, $this->payload())
            ->assertStatus(403);
    }

    public function test_the_owner_cannot_change_the_owner_status_or_type(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, $this->payload([
            'user_id' => $other->id,
            'status' => 'sold',
            'removed_reason' => 'sneaky',
            'type' => 'service',
        ]))->assertStatus(200);

        $this->assertDatabaseHas('advertisements', [
            'id' => $ad->id,
            'user_id' => $owner->id,
            'status' => 'active',
            'removed_reason' => null,
            'type' => 'product',
        ]);
    }

    public function test_editing_validates_the_data(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['title', 'description', 'price', 'category_id', 'location_id']);

        $serviceCategory = Category::query()->where('type', 'service')->value('id');
        $this->actingAs($owner)->putJson('/api/advertisements/'.$ad->id, $this->payload(['category_id' => $serviceCategory]))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category_id']);
    }

    public function test_editing_a_missing_or_deleted_ad_gives_404(): void
    {
        $owner = User::factory()->create();
        $deleted = Advertisement::factory()->create(['user_id' => $owner->id]);
        $deleted->delete();

        $this->actingAs($owner)->putJson('/api/advertisements/999999999', $this->payload())
            ->assertStatus(404);
        $this->actingAs($owner)->putJson('/api/advertisements/'.$deleted->id, $this->payload())
            ->assertStatus(404);
    }

    // ---------------------------------------------------------------
    // Delete (DELETE)
    // ---------------------------------------------------------------

    public function test_the_owner_can_delete_their_ad_and_it_is_a_soft_delete(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(204);

        // The row is still in the database, only marked as deleted.
        $this->assertSoftDeleted($ad);
        $this->getJson('/api/advertisements/'.$ad->id)->assertStatus(404);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $owner->id,
            'action' => 'advertisement_deleted',
            'subject_id' => $ad->id,
        ]);
    }

    public function test_another_user_cannot_delete_the_ad(): void
    {
        $ad = Advertisement::factory()->create();

        $this->actingAs(User::factory()->create())
            ->deleteJson('/api/advertisements/'.$ad->id)
            ->assertStatus(403);

        $this->assertNotSoftDeleted($ad);
    }

    public function test_an_administrator_cannot_delete_other_peoples_ads_through_this_route(): void
    {
        $ad = Advertisement::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->deleteJson('/api/advertisements/'.$ad->id)
            ->assertStatus(403);

        $this->assertNotSoftDeleted($ad);
    }

    public function test_a_guest_cannot_delete_an_ad(): void
    {
        $ad = Advertisement::factory()->create();

        $this->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(401);

        $this->assertNotSoftDeleted($ad);
    }

    public function test_the_owner_can_delete_an_ad_that_was_removed(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->removed()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(204);
    }

    public function test_deleting_twice_gives_404_the_second_time(): void
    {
        $owner = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(204);
        $this->actingAs($owner)->deleteJson('/api/advertisements/'.$ad->id)->assertStatus(404);
    }

    // ---------------------------------------------------------------
    // Guard against forgetting the policy on a future route
    // ---------------------------------------------------------------

    public function test_every_route_that_changes_an_ad_has_an_ownership_check(): void
    {
        $writeRoutes = collect(Route::getRoutes()->getRoutes())->filter(function ($route) {
            return str_starts_with($route->uri(), 'api/advertisements/{')
                && array_intersect($route->methods(), ['PUT', 'PATCH', 'DELETE']);
        });

        $this->assertGreaterThanOrEqual(2, $writeRoutes->count());

        foreach ($writeRoutes as $route) {
            $hasPolicyCheck = collect($route->middleware())
                ->contains(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'can:'));

            $this->assertTrue(
                $hasPolicyCheck,
                "Route {$route->methods()[0]} {$route->uri()} changes an ad but has no 'can:' ownership middleware."
            );
        }
    }
}
