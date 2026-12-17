<?php

namespace Tests\Feature\Security;

use App\Models\AdImage;
use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Location;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 17, Task 4b: mass assignment, and code-integrity checks.
 *
 * Mass assignment = the client sends extra JSON fields ("role": "admin") and
 * the server blindly copies them into the database. Defences: $fillable lists
 * on every model + FormRequest validated() + setting sensitive fields only in
 * trusted server code (forceFill). A test passes when the attack FAILS.
 */
class A08MassAssignmentAndIntegrityTest extends TestCase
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

    // ---------------------------------------------------------------
    // Tripwire: dangerous columns must never become fillable
    // ---------------------------------------------------------------

    /** @return array<string, array{0: class-string, 1: string}> */
    public static function dangerousColumns(): array
    {
        return [
            'User.role' => [User::class, 'role'],
            'User.status' => [User::class, 'status'],
            'User.id' => [User::class, 'id'],
            'User.email_verified_at' => [User::class, 'email_verified_at'],
            'Advertisement.user_id' => [Advertisement::class, 'user_id'],
            'Advertisement.status' => [Advertisement::class, 'status'],
            'Advertisement.removed_reason' => [Advertisement::class, 'removed_reason'],
            'Advertisement.id' => [Advertisement::class, 'id'],
            'Conversation.buyer_id' => [Conversation::class, 'buyer_id'],
            'Conversation.seller_id' => [Conversation::class, 'seller_id'],
            'Message.sender_id' => [Message::class, 'sender_id'],
            'Message.conversation_id' => [Message::class, 'conversation_id'],
            'Message.read_at' => [Message::class, 'read_at'],
            'AdImage.advertisement_id' => [AdImage::class, 'advertisement_id'],
        ];
    }

    /** @param class-string $model */
    #[DataProvider('dangerousColumns')]
    public function test_attack_dangerous_columns_are_not_mass_assignable(string $model, string $column): void
    {
        $this->assertFalse((new $model)->isFillable($column), "$model::$column must not be fillable.");
    }

    // ---------------------------------------------------------------
    // Attack: extra fields through the real endpoints
    // ---------------------------------------------------------------

    public function test_attack_extra_fields_when_creating_an_ad(): void
    {
        $user = User::factory()->create();

        $id = $this->actingAs($user)->postJson('/api/advertisements', [
            'type' => 'product',
            'title' => 'Mass assignment attempt',
            'description' => 'Trying to set columns that belong to the server.',
            'price' => 5000,
            'category_id' => Category::query()->where('type', 'product')->value('id'),
            'location_id' => Location::query()->value('id'),
            // the attack:
            'id' => 999999,
            'user_id' => User::factory()->create()->id,
            'status' => 'sold',
            'removed_reason' => 'pre-filled',
            'created_at' => '2001-01-01 00:00:00',
            'deleted_at' => '2001-01-01 00:00:00',
        ])->assertCreated()->json('data.id');

        $ad = Advertisement::query()->findOrFail($id);

        $this->assertNotSame(999999, $ad->id);
        $this->assertSame($user->id, $ad->user_id);
        $this->assertSame('active', $ad->status);
        $this->assertNull($ad->removed_reason);
        $this->assertNull($ad->deleted_at);
        $this->assertGreaterThan(2020, (int) $ad->created_at->format('Y'));
    }

    public function test_attack_extra_fields_when_sending_a_message(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $impersonated = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", [
            'body' => 'Hello, is it available?',
            // the attack:
            'sender_id' => $impersonated->id,
            'read_at' => now()->toDateTimeString(),
            'buyer_id' => $impersonated->id,
            'seller_id' => $buyer->id,
        ])->assertCreated();

        $message = Message::query()->where('body', 'Hello, is it available?')->firstOrFail();
        $conversation = Conversation::query()->findOrFail($message->conversation_id);

        $this->assertSame($buyer->id, $message->sender_id, 'The sender is the logged-in user, never a client value.');
        $this->assertNull($message->read_at);
        $this->assertSame($buyer->id, $conversation->buyer_id);
        $this->assertSame($seller->id, $conversation->seller_id);
    }

    public function test_attack_extra_fields_when_replying(): void
    {
        $seller = User::factory()->create();
        $buyer = User::factory()->create();
        $ad = Advertisement::factory()->create(['user_id' => $seller->id]);

        $this->actingAs($buyer)->postJson("/api/advertisements/{$ad->id}/messages", ['body' => 'First message'])->assertCreated();
        $conversation = Conversation::query()->where('advertisement_id', $ad->id)->firstOrFail();

        $this->actingAs($seller)->postJson("/api/conversations/{$conversation->id}/messages", [
            'body' => 'Seller reply',
            'sender_id' => $buyer->id,
            'conversation_id' => 999999,
        ])->assertCreated();

        $reply = Message::query()->where('body', 'Seller reply')->firstOrFail();

        $this->assertSame($seller->id, $reply->sender_id);
        $this->assertSame($conversation->id, $reply->conversation_id);
    }

    public function test_attack_extra_fields_when_an_admin_changes_a_status(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create();

        $this->actingAs($admin)->patchJson("/api/admin/users/{$target->id}/status", [
            'status' => 'suspended',
            // the attack:
            'role' => 'admin',
            'email' => 'changed@example.com',
        ])->assertOk();

        $fresh = $target->fresh();

        $this->assertSame('suspended', $fresh->status);
        $this->assertSame('user', $fresh->role);
        $this->assertSame($target->email, $fresh->email);
    }

    // ---------------------------------------------------------------
    // Code integrity (OWASP A08 proper): nothing in our code executes or
    // unpacks data it should not trust, and no third-party script is loaded.
    // ---------------------------------------------------------------

    public function test_backend_code_has_no_eval_unserialize_or_shell_calls(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            foreach (file($file->getPathname()) as $number => $line) {
                $trimmed = ltrim($line);

                if (str_starts_with($trimmed, '*') || str_starts_with($trimmed, '//') || str_starts_with($trimmed, '/*')) {
                    continue; // comments
                }

                if (preg_match('/(?<![>:\w$])(eval|unserialize|shell_exec|passthru|proc_open|popen|system|exec)\s*\(/', $line)) {
                    $found[] = substr($file->getPathname(), strlen(app_path()) + 1).':'.($number + 1).'  '.trim($line);
                }
            }
        }

        $this->assertSame([], $found, "Dangerous calls found:\n".implode("\n", $found));
    }

    public function test_the_frontend_loads_no_script_from_another_website(): void
    {
        $index = realpath(base_path('../frontend/index.html'));

        if ($index === false) {
            $this->markTestSkipped('frontend/index.html not found next to the backend folder.');
        }

        $html = file_get_contents($index);

        $this->assertSame(0, preg_match('#<script[^>]+src=["\'](https?:)?//#i', $html), 'A <script> from another website can take over the page.');
    }

    public function test_dependency_lock_files_exist_so_installs_are_repeatable(): void
    {
        $this->assertFileExists(base_path('composer.lock'));

        $npmLock = realpath(base_path('../frontend/package-lock.json'));

        if ($npmLock === false) {
            $this->markTestSkipped('frontend/package-lock.json not found next to the backend folder.');
        }

        $this->assertFileExists($npmLock);
    }
}
