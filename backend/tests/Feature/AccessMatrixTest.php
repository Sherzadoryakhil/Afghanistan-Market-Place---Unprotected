<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 7, Task 5: the access matrix.
 *
 * Every kind of visitor is tried against every route. Each row of the
 * matrix is one test, so a failure names the exact visitor and route.
 * This is the evidence for REQ-28, REQ-29 and REQ-32.
 *
 * When a later phase adds routes, add them to $routes below.
 */
class AccessMatrixTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Expected HTTP status per visitor, for each route.
     * Visitor order: guest, user, admin, suspended, blocked, suspended_admin.
     */
    private static function routes(): array
    {
        return [
            // PUBLIC: everybody gets in, even guests and suspended users
            ['GET', '/api/ping',       [200, 200, 200, 200, 200, 200]],
            ['GET', '/api/categories', [200, 200, 200, 200, 200, 200]],
            ['GET', '/api/locations',  [200, 200, 200, 200, 200, 200]],
            ['GET', '/api/advertisements', [200, 200, 200, 200, 200, 200]],
            ['GET', '/api/advertisements/{advertisement}', [200, 200, 200, 200, 200, 200]],

            // LOGGED IN: guests get 401, inactive accounts get 403
            ['GET', '/api/user',       [401, 200, 200, 403, 403, 403]],
            ['GET', '/api/my/advertisements', [401, 200, 200, 403, 403, 403]],
            ['GET', '/api/conversations', [401, 200, 200, 403, 403, 403]],
            // Somebody else's ad, empty body: allowed visitors stop at validation (422).
            ['POST', '/api/advertisements/{advertisement}/messages', [401, 422, 422, 403, 403, 403]],
            ['GET', '/api/profile', [401, 200, 200, 403, 403, 403]],
            // Empty body: allowed visitors pass the guards and stop at validation (422).
            ['PUT', '/api/profile', [401, 422, 422, 403, 403, 403]],
            ['PUT', '/api/profile/password', [401, 422, 422, 403, 403, 403]],
            // Empty body: allowed visitors pass the guards and stop at validation (422).
            ['POST', '/api/advertisements', [401, 422, 422, 403, 403, 403]],
            // Edit and delete: the sample ad belongs to somebody else, so every
            // logged-in visitor is refused (403). Ownership itself is tested in
            // AdvertisementOwnershipTest.
            ['PUT', '/api/advertisements/{advertisement}', [401, 403, 403, 403, 403, 403]],
            ['DELETE', '/api/advertisements/{advertisement}', [401, 403, 403, 403, 403, 403]],
            // Upload: someone else's ad, so every logged-in visitor gets 403.
            ['POST', '/api/advertisements/{advertisement}/images', [401, 403, 403, 403, 403, 403]],

            // LOGOUT: any logged-in account may leave, even a suspended one
            ['POST', '/api/logout',    [401, 204, 204, 204, 204, 204]],

            // ADMIN ONLY: guests 401, normal users 403, inactive accounts 403
            ['GET', '/api/admin/stats', [401, 403, 200, 403, 403, 403]],
            ['GET', '/api/admin/users', [401, 403, 200, 403, 403, 403]],
            ['GET', '/api/admin/advertisements', [401, 403, 200, 403, 403, 403]],
            ['GET', '/api/admin/activity-logs', [401, 403, 200, 403, 403, 403]],
            // Empty body: the admin passes the guards and stops at validation (422).
            ['POST', '/api/admin/advertisements/{advertisement}/remove', [401, 403, 422, 403, 403, 403]],
            // The sample ad is not removed, so there is nothing to restore (422 for the admin).
            ['POST', '/api/admin/advertisements/{advertisement}/restore', [401, 403, 422, 403, 403, 403]],
        ];
    }

    /**
     * Public routes that need a request body, so they are tested in detail
     * in AuthTest instead of in this matrix.
     */
    private static function testedElsewhere(): array
    {
        return [
            'POST /api/register',
            'POST /api/login',
            // needs a real image record; tested in AdImageUploadTest
            'DELETE /api/advertisements/{advertisement}/images/{image}',
            // need a real conversation; tested in MessagingTest
            'GET /api/conversations/{conversation}',
            'POST /api/conversations/{conversation}/messages',
            // need a real user; tested in AdminManagementTest
            'GET /api/admin/users/{user}',
            'PATCH /api/admin/users/{user}/status',
        ];
    }

    private static function visitors(): array
    {
        return ['guest', 'user', 'admin', 'suspended', 'blocked', 'suspended_admin'];
    }

    public static function accessMatrix(): array
    {
        $cases = [];

        foreach (self::routes() as [$method, $uri, $expectedStatuses]) {
            foreach (self::visitors() as $index => $visitor) {
                $cases["{$visitor} -> {$method} {$uri}"] = [
                    $visitor,
                    $method,
                    $uri,
                    $expectedStatuses[$index],
                ];
            }
        }

        return $cases;
    }

    private function makeVisitor(string $visitor): ?User
    {
        return match ($visitor) {
            'guest' => null,
            'user' => User::factory()->create(),
            'admin' => User::factory()->admin()->create(),
            'suspended' => User::factory()->suspended()->create(),
            'blocked' => User::factory()->blocked()->create(),
            'suspended_admin' => User::factory()->admin()->suspended()->create(),
        };
    }

    #[DataProvider('accessMatrix')]
    public function test_access_matrix(string $visitor, string $method, string $uri, int $expectedStatus): void
    {
        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);

        $user = $this->makeVisitor($visitor);

        $client = $user ? $this->actingAs($user) : $this;

        // Routes with a {placeholder} are called with a real record.
        $uri = str_replace(
            '{advertisement}',
            (string) Advertisement::factory()->create()->id,
            $uri
        );

        $client->json($method, $uri)->assertStatus($expectedStatus);
    }

    public function test_the_matrix_covers_every_route_that_exists(): void
    {
        // If someone adds an API route and forgets the matrix, this fails.
        $registered = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'api/'))
            ->flatMap(fn ($route) => collect($route->methods())
                ->reject(fn ($method) => in_array($method, ['HEAD', 'OPTIONS'], true))
                ->map(fn ($method) => $method.' /'.$route->uri()))
            ->unique()
            ->reject(fn ($route) => in_array($route, self::testedElsewhere(), true))
            ->sort()
            ->values()
            ->all();

        $covered = collect(self::routes())
            ->map(fn ($row) => $row[0].' '.$row[1])
            ->sort()
            ->values()
            ->all();

        $this->assertSame(
            $registered,
            $covered,
            'The access matrix and the real API routes are out of sync. Update $routes in AccessMatrixTest.'
        );
    }
}
