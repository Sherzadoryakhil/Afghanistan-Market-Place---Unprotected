<?php

namespace Tests\Feature\Security;

use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Phase 17, Task 2b: OWASP Top 10:2025 A05 "Injection", cross-site scripting (XSS) part.
 *
 * Decision D-16: the server stores text exactly as typed and the browser layer
 * (React) turns it into harmless text when it shows it ("output encoding").
 * Cleaning on input would damage honest text such as "size < 5" and gives a
 * false feeling of safety. So the server-side checks here are:
 *   1. the API answers as JSON (never as an HTML page the browser would run),
 *   2. the stored text is returned unchanged,
 * and the second half of the defence is checked in the frontend source code
 * (test_frontend_source_has_no_dangerous_html_sinks) and by the manual
 * browser attack in INSTRUCTIONS.md.
 */
class A05XssTest extends TestCase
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

    private const PAYLOADS = [
        '<script>alert(1)</script>',
        '<img src=x onerror=alert(1)>',
        '"><svg onload=alert(1)>',
        "javascript:alert(document.cookie)",
    ];

    public function test_attack_script_in_an_ad_is_returned_as_json_text_not_as_html(): void
    {
        $user = User::factory()->create();

        foreach (self::PAYLOADS as $payload) {
            $id = $this->actingAs($user)->postJson('/api/advertisements', [
                'type' => 'product',
                'title' => 'XSS test '.$payload,
                'description' => 'Description '.$payload.' with enough characters.',
                'price' => 1000,
                'category_id' => Category::query()->where('type', 'product')->value('id'),
                'location_id' => Location::query()->value('id'),
            ])->assertCreated()->json('data.id');

            $response = $this->getJson('/api/advertisements/'.$id)->assertOk();

            // 1. The browser must treat the answer as data, not as a page.
            $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
            // 2. The text is returned exactly as typed (React will show it as text).
            $response->assertJsonPath('data.title', 'XSS test '.$payload);
        }
    }

    public function test_attack_script_in_a_chat_message_is_returned_as_json_text(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);
        $payload = '<img src=x onerror=alert(1)>';

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => $payload])
            ->assertCreated()
            ->assertJsonPath('data.body', $payload);

        $conversation = \App\Models\Conversation::query()->where('advertisement_id', $ad->id)->firstOrFail();
        $response = $this->actingAs($seller)->getJson('/api/conversations/'.$conversation->id)->assertOk();
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_attack_script_in_the_profile_name_is_returned_as_json_text(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->putJson('/api/profile', ['name' => '<script>alert(1)</script>'])->assertOk();

        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_attack_error_messages_do_not_come_back_as_html(): void
    {
        // A page that does not exist, asked for by a browser-like client, must still be JSON for /api.
        $response = $this->getJson('/api/<script>alert(1)</script>');

        $response->assertNotFound();
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    /**
     * The other half of the XSS defence lives in React. This test reads the
     * frontend source and fails if anyone ever adds a way to put raw HTML into the page.
     */
    public function test_frontend_source_has_no_dangerous_html_sinks(): void
    {
        $dir = realpath(base_path('../frontend/src'));

        if ($dir === false) {
            $this->markTestSkipped('Frontend folder not found next to backend; run this test from the project layout backend/ + frontend/.');
        }

        $forbidden = [
            'dangerouslySetInnerHTML',
            '.innerHTML',
            '.outerHTML',
            'insertAdjacentHTML',
            'document.write',
            'eval(',
            'new Function(',
            'javascript:',
        ];

        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! preg_match('/\.(jsx?|tsx?)$/', $file->getFilename())) {
                continue;
            }

            $text = file_get_contents($file->getPathname());

            foreach ($forbidden as $needle) {
                if (str_contains($text, $needle)) {
                    $found[] = $needle.' in '.substr($file->getPathname(), strlen($dir) + 1);
                }
            }
        }

        $this->assertSame([], $found, "Dangerous HTML sinks found in the frontend:\n".implode("\n", $found));
    }
}
