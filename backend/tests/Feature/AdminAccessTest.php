<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 7, Task 3: role-based access control for admin routes
 * (REQ-28, REQ-29, REQ-32, BR-4).
 */
class AdminAccessTest extends TestCase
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

    public function test_a_guest_gets_401_on_admin_routes(): void
    {
        $this->getJson('/api/admin/stats')->assertStatus(401);
    }

    public function test_a_normal_user_gets_403_on_admin_routes_and_it_is_logged(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/admin/stats')
            ->assertStatus(403)
            ->assertJsonPath('message', 'You do not have permission to access this resource.');

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'admin_access_denied',
        ]);
    }

    public function test_an_admin_can_read_the_stats(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/admin/stats')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'users' => ['total', 'active', 'suspended', 'blocked'],
                    'advertisements' => ['total'],
                ],
            ]);
    }

    public function test_a_suspended_admin_is_refused(): void
    {
        $admin = User::factory()->admin()->suspended()->create();

        $this->actingAs($admin)->getJson('/api/admin/stats')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your account is suspended. Please contact an administrator.');
    }

    public function test_the_role_is_checked_on_every_request(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->getJson('/api/admin/stats')->assertStatus(200);

        // The admin is demoted while logged in.
        $admin->forceFill(['role' => 'user'])->save();

        $this->getJson('/api/admin/stats')->assertStatus(403);
    }

    public function test_every_admin_route_is_protected_by_all_three_middleware(): void
    {
        $adminRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/admin'));

        $this->assertNotEmpty($adminRoutes, 'No /api/admin routes found.');

        foreach ($adminRoutes as $route) {
            $middleware = $route->middleware();

            foreach (['auth:sanctum', 'active', 'admin'] as $required) {
                $this->assertContains(
                    $required,
                    $middleware,
                    "Route {$route->uri()} is missing the '{$required}' middleware."
                );
            }
        }
    }
}
