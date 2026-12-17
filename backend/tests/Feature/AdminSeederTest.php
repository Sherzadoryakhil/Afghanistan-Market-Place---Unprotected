<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 7, Task 4: creating the first administrator safely (BR-4).
 */
class AdminSeederTest extends TestCase
{
    use DatabaseTransactions;

    private function configureAdmin(?string $email, ?string $password, string $name = 'Site Admin'): void
    {
        config(['marketplace.admin' => [
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]]);
    }

    public function test_the_seeder_creates_an_active_admin_with_a_hashed_password(): void
    {
        $this->configureAdmin('Seeded.Admin@Example.test', 'StrongPass12345');

        $this->seed(AdminSeeder::class);

        $admin = User::where('email', 'seeded.admin@example.test')->firstOrFail();
        $this->assertSame('admin', $admin->role);
        $this->assertSame('active', $admin->status);
        $this->assertNotSame('StrongPass12345', $admin->password);
        $this->assertTrue(Hash::check('StrongPass12345', $admin->password));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'admin_created',
        ]);
    }

    public function test_running_the_seeder_twice_creates_only_one_admin(): void
    {
        $this->configureAdmin('seeded.admin@example.test', 'StrongPass12345');

        $this->seed(AdminSeeder::class);
        $this->seed(AdminSeeder::class);

        $this->assertSame(1, User::where('email', 'seeded.admin@example.test')->count());
    }

    public function test_the_seeder_does_nothing_when_it_is_not_configured(): void
    {
        $this->configureAdmin(null, null);
        $before = User::count();

        $this->seed(AdminSeeder::class);

        $this->assertSame($before, User::count());
    }

    public function test_the_seeder_refuses_a_weak_password(): void
    {
        $this->configureAdmin('weak.admin@example.test', 'short1');

        $this->seed(AdminSeeder::class);

        $this->assertDatabaseMissing('users', ['email' => 'weak.admin@example.test']);
    }

    public function test_an_existing_user_is_promoted_and_keeps_their_password(): void
    {
        $user = User::factory()->create([
            'email' => 'already@example.test',
            'password' => 'MyOwnPass123',
        ]);

        $this->configureAdmin('already@example.test', 'StrongPass12345');
        $this->seed(AdminSeeder::class);

        $user->refresh();
        $this->assertSame('admin', $user->role);
        $this->assertTrue(Hash::check('MyOwnPass123', $user->password));
        $this->assertFalse(Hash::check('StrongPass12345', $user->password));
    }

    public function test_the_seeded_admin_can_log_in_and_is_reported_as_admin(): void
    {
        $this->configureAdmin('seeded.admin@example.test', 'StrongPass12345');
        $this->seed(AdminSeeder::class);

        $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Referer' => 'http://localhost:5173/',
            'Accept' => 'application/json',
        ]);

        $this->postJson('/api/login', [
            'email' => 'seeded.admin@example.test',
            'password' => 'StrongPass12345',
        ])->assertStatus(200)->assertJsonPath('data.role', 'admin');
    }
}
