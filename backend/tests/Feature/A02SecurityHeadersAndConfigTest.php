<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Phase 17, Task 5a: OWASP Top 10:2025 A02 "Security Misconfiguration".
 * Attacks: clickjacking (our site inside someone else's frame), content-type
 * sniffing, downgrade to http, leaking internals through error pages, and
 * forgotten files or routes that give strangers a way in.
 */
class A02SecurityHeadersAndConfigTest extends TestCase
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

    private function assertHardened($response, string $where): void
    {
        $h = $response->headers;

        $this->assertSame('nosniff', $h->get('X-Content-Type-Options'), "$where: X-Content-Type-Options");
        $this->assertSame('DENY', $h->get('X-Frame-Options'), "$where: X-Frame-Options");
        $this->assertSame('strict-origin-when-cross-origin', $h->get('Referrer-Policy'), "$where: Referrer-Policy");
        $this->assertStringContainsString('camera=()', (string) $h->get('Permissions-Policy'), "$where: Permissions-Policy");
    }

    public function test_attack_clickjacking_and_sniffing_are_blocked_on_every_kind_of_answer(): void
    {
        $user = User::factory()->create();

        $this->assertHardened($this->getJson('/api/ping')->assertOk(), '200 answer');
        $this->assertHardened($this->getJson('/api/does-not-exist')->assertNotFound(), '404 answer');
        $this->assertHardened($this->getJson('/api/user')->assertUnauthorized(), '401 answer');
        $this->assertHardened($this->actingAs($user)->getJson('/api/admin/stats')->assertForbidden(), '403 answer');
        $this->assertHardened($this->postJson('/api/register', [])->assertStatus(422), '422 answer');
    }

    public function test_api_answers_carry_a_content_security_policy_that_allows_nothing(): void
    {
        $csp = (string) $this->getJson('/api/ping')->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    public function test_hsts_is_sent_only_over_https(): void
    {
        $this->assertNull($this->getJson('http://localhost/api/ping')->headers->get('Strict-Transport-Security'));

        $secure = $this->getJson('https://localhost/api/ping')->headers->get('Strict-Transport-Security');
        $this->assertStringContainsString('max-age=', (string) $secure);
    }

    public function test_attack_an_unexpected_error_does_not_reveal_internals_when_debug_is_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_boom', fn () => throw new \RuntimeException('secret internal detail'));

        $response = $this->getJson('/api/_boom')->assertStatus(500);
        $body = $response->getContent();

        $this->assertSame('Server Error', $response->json('message'));
        foreach (['secret internal detail', 'RuntimeException', 'trace', base_path(), '.php'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "The error answer leaks: $leak");
        }
    }

    public function test_control_debug_mode_would_leak_everything_so_it_must_be_off_in_production(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/_boom2', fn () => throw new \RuntimeException('secret internal detail'));

        $this->getJson('/api/_boom2')->assertStatus(500)->assertSee('secret internal detail');
    }

    public function test_attack_forgotten_files_in_the_public_folder(): void
    {
        $bad = [];

        foreach (scandir(public_path()) as $name) {
            if (in_array($name, ['.', '..'], true)) {
                continue;
            }

            if (preg_match('/^\.env|\.(sql|bak|old|orig|log|zip|tar|gz|7z)$|^phpinfo|^info\.php$|^adminer|^dump/i', $name)) {
                $bad[] = $name;
            }
        }

        $this->assertSame([], $bad, 'Files that must never be public: '.implode(', ', $bad));
    }

    public function test_attack_no_debug_tools_are_exposed_as_routes(): void
    {
        $exposed = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => preg_match('#(^|/)(_ignition|_debugbar|telescope|horizon|phpinfo|adminer|pulse|log-viewer)#i', $uri))
            ->values()
            ->all();

        $this->assertSame([], $exposed);
    }
}
