<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Advertisement;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Location;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class Phase4Check extends Command
{
    protected $signature = 'phase4:check';

    protected $description = 'Tests the Phase 4 database design. All test data is rolled back at the end.';

    private int $passed = 0;

    private int $failed = 0;

    public function handle(): int
    {
        $this->info('Phase 4 database check (all changes are rolled back at the end)');
        $this->newLine();

        // A transaction groups changes together. rollBack() undoes all of them,
        // so this test leaves no data behind.
        DB::beginTransaction();

        try {
            $this->runChecks();
        } finally {
            DB::rollBack();
        }

        $this->newLine();
        $left = User::where('email', 'like', 'phase4-%')->count();
        $this->line('Test users left in database: ' . $left . ' (should be 0)');
        $this->line("Passed: {$this->passed}   Failed: {$this->failed}");

        return $this->failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function check(string $name, callable $test): void
    {
        $note = '';

        try {
            $ok = (bool) $test();
        } catch (\Throwable $e) {
            $ok = false;
            $note = '   -> ' . substr($e->getMessage(), 0, 150);
        }

        if ($ok) {
            $this->passed++;
            $this->line("<fg=green>PASS</>  {$name}");
        } else {
            $this->failed++;
            $this->line("<fg=red>FAIL</>  {$name}{$note}");
        }
    }

    // True when the database itself rejects the action.
    private function dbRejects(callable $action): bool
    {
        try {
            $action();
        } catch (QueryException $e) {
            return true;
        }

        return false;
    }

    private function runChecks(): void
    {
        $category = Category::where('type', 'product')->first();
        $location = Location::first();

        if (! $category || ! $location) {
            $this->error('No categories or locations found. Run: php artisan migrate:fresh --seed');
            $this->failed++;

            return;
        }

        $seller = null;
        $buyer = null;
        $ad = null;
        $conversation = null;

        $this->check('New user gets role=user and status=active', function () use (&$seller) {
            $seller = User::create([
                'name' => 'Phase4 Seller',
                'email' => 'phase4-seller@example.test',
                'phone' => '0700000000',
                'password' => 'Secret123!',
            ]);
            $seller->refresh();

            return $seller->role === 'user' && $seller->status === 'active';
        });

        $this->check('Password is stored hashed, not as plain text', function () use (&$seller) {
            return $seller->password !== 'Secret123!' && Hash::check('Secret123!', $seller->password);
        });

        $this->check('Mass assignment cannot create an admin', function () {
            $u = User::create([
                'name' => 'Phase4 Sneaky',
                'email' => 'phase4-sneaky@example.test',
                'password' => 'Secret123!',
                'role' => 'admin',
                'status' => 'blocked',
            ]);
            $u->refresh();

            return $u->role === 'user' && $u->status === 'active';
        });

        $this->check('Database rejects a duplicate email', function () {
            return $this->dbRejects(function () {
                User::create([
                    'name' => 'Duplicate',
                    'email' => 'phase4-seller@example.test',
                    'password' => 'Secret123!',
                ]);
            });
        });

        $this->check('Ad is created through the user relationship', function () use (&$seller, &$ad, $category, $location) {
            $ad = $seller->advertisements()->create([
                'category_id' => $category->id,
                'location_id' => $location->id,
                'type' => 'product',
                'title' => 'Phase4 Test Laptop',
                'description' => 'Used laptop in good condition',
                'price' => 25000,
            ]);
            $ad->refresh();

            return (int) $ad->user_id === (int) $seller->id
                && $ad->status === 'active'
                && $ad->category->type === 'product'
                && (int) $ad->location->id === (int) $location->id;
        });

        $this->check('Database rejects an invalid ad type (enum)', function () use (&$seller, $category, $location) {
            return $this->dbRejects(function () use ($seller, $category, $location) {
                DB::table('advertisements')->insert([
                    'user_id' => $seller->id,
                    'category_id' => $category->id,
                    'location_id' => $location->id,
                    'type' => 'hacker',
                    'title' => 'Bad type',
                    'description' => 'Should be rejected',
                ]);
            });
        });

        $this->check('Database refuses to delete a category that ads use', function () use ($category) {
            return $this->dbRejects(function () use ($category) {
                DB::table('categories')->where('id', $category->id)->delete();
            });
        });

        $this->check('Ad images are linked to the ad', function () use (&$ad) {
            $ad->images()->create(['file_path' => 'ads/phase4-test.jpg', 'sort_order' => 0]);

            return $ad->images()->count() === 1;
        });

        $this->check('Conversation links buyer, seller and ad', function () use (&$seller, &$buyer, &$ad, &$conversation) {
            $buyer = User::create([
                'name' => 'Phase4 Buyer',
                'email' => 'phase4-buyer@example.test',
                'password' => 'Secret123!',
            ]);

            $conversation = new Conversation(['advertisement_id' => $ad->id]);
            $conversation->buyer_id = $buyer->id;
            $conversation->seller_id = $seller->id;
            $conversation->save();
            $conversation->refresh();

            return (int) $conversation->buyer->id === (int) $buyer->id
                && (int) $conversation->seller->id === (int) $seller->id
                && (int) $conversation->advertisement->id === (int) $ad->id;
        });

        $this->check('Database rejects a duplicate conversation for the same ad', function () use (&$seller, &$buyer, &$ad) {
            return $this->dbRejects(function () use ($seller, $buyer, $ad) {
                $c = new Conversation(['advertisement_id' => $ad->id]);
                $c->buyer_id = $buyer->id;
                $c->seller_id = $seller->id;
                $c->save();
            });
        });

        $this->check('Message is saved and linked to its sender', function () use (&$buyer, &$conversation) {
            $m = $conversation->messages()->make(['body' => 'Hello, is this still available?']);
            $m->sender_id = $buyer->id;
            $m->save();
            $m->refresh();

            return $conversation->messages()->count() === 1
                && (int) $m->sender->id === (int) $buyer->id;
        });

        $this->check('Only the two participants can see the conversation', function () use (&$seller, &$buyer) {
            $outsider = User::create([
                'name' => 'Phase4 Outsider',
                'email' => 'phase4-outsider@example.test',
                'password' => 'Secret123!',
            ]);

            $countFor = function (User $u) {
                return Conversation::where('buyer_id', $u->id)
                    ->orWhere('seller_id', $u->id)
                    ->count();
            };

            return $countFor($buyer) === 1
                && $countFor($seller) === 1
                && $countFor($outsider) === 0;
        });

        $this->check('Soft delete hides an ad but keeps the row', function () use (&$ad) {
            $ad->delete();

            return Advertisement::find($ad->id) === null
                && Advertisement::withTrashed()->find($ad->id) !== null;
        });

        $this->check('Activity log fills created_at automatically', function () use (&$seller) {
            $log = ActivityLog::create([
                'user_id' => $seller->id,
                'action' => 'phase4_test',
                'ip_address' => '127.0.0.1',
            ]);
            $log->refresh();

            return $log->created_at !== null;
        });
    }
}
