<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 17, Task 3b: OWASP Top 10:2025 A04 "Cryptographic Failures" (passwords,
 * cookies) and the cross-origin side of CSRF (CORS).
 *
 * CSRF tokens themselves cannot be tested here: Laravel switches the CSRF
 * check off while PHPUnit runs. They are attacked by hand (INSTRUCTIONS.md, step 3).
 */
class A04CookiesCorsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeaders(['Accept' => 'application/json']);
    }

    public function test_attack_passwords_are_stored_as_bcrypt_hashes_not_text(): void
    {
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/'])
            ->postJson('/api/register', [
                'name' => 'Hash Check',
                'email' => 'hash.check@example.com',
                'password' => 'PlainText123',
                'password_confirmation' => 'PlainText123',
            ])->assertCreated();

        $stored = (string) User::query()->where('email', 'hash.check@example.com')->value('password');

        $this->assertNotSame('PlainText123', $stored);
        $this->assertStringStartsWith('$2y$', $stored);
        $this->assertTrue(Hash::check('PlainText123', $stored));
    }

    public function test_attack_no_response_ever_contains_the_password_hash(): void
    {
        $user = User::factory()->create();

        foreach (['/api/user', '/api/profile'] as $url) {
            $this->actingAs($user)->getJson($url)
                ->assertOk()
                ->assertJsonMissingPath('data.password')
                ->assertDontSee($user->password, false)
                ->assertDontSee('remember_token');
        }
    }

    public function test_the_session_cookie_cannot_be_read_by_javascript_and_is_not_sent_cross_site(): void
    {
        $this->assertTrue(config('session.http_only'), 'HttpOnly must be on: JavaScript (and XSS) cannot read the session cookie.');
        $this->assertContains(config('session.same_site'), ['lax', 'strict'], 'SameSite must be lax or strict (CSRF defence).');
        $this->assertLessThanOrEqual(240, (int) config('session.lifetime'), 'Sessions should not live for days.');
    }

    public function test_attack_a_foreign_website_gets_no_cross_origin_permission(): void
    {
        // Browser "preflight" question from an evil site: "may I send requests with the user's cookies?"
        $evil = $this->call('OPTIONS', '/api/advertisements', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil.example',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertNotSame('https://evil.example', $evil->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('*', $evil->headers->get('Access-Control-Allow-Origin'));

        // And a normal call that merely carries the evil Origin gets no permission headers either.
        $call = $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/advertisements');
        $this->assertNotSame('https://evil.example', $call->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_control_our_own_frontend_is_allowed_with_cookies(): void
    {
        $ok = $this->call('OPTIONS', '/api/advertisements', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:5173',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
        ]);

        $this->assertSame('http://localhost:5173', $ok->headers->get('Access-Control-Allow-Origin'));
        $this->assertSame('true', $ok->headers->get('Access-Control-Allow-Credentials'));
    }
}
