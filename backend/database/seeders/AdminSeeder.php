<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Creates the first administrator (BR-4).
 *
 * Run it on purpose, from the command line only:
 *     php artisan db:seed --class=AdminSeeder
 *
 * It is NOT called from DatabaseSeeder, so "migrate:fresh --seed" never
 * creates an admin by accident. There is no API endpoint that can create
 * or promote an admin: registration ignores 'role' completely.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $name = config('marketplace.admin.name');
        $email = strtolower(trim((string) config('marketplace.admin.email')));
        $password = (string) config('marketplace.admin.password');

        if ($email === '' || $password === '') {
            $this->command?->error('Set ADMIN_EMAIL and ADMIN_PASSWORD in your .env file first.');

            return;
        }

        // Admin accounts get a stricter password rule than normal users.
        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => ['required', 'email:rfc'],
                'password' => ['required', Password::min(12)->letters()->mixedCase()->numbers()],
            ]
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->command?->error($message);
            }

            return;
        }

        $existing = User::where('email', $email)->first();

        if ($existing) {
            // The person already registered normally: promote, keep the password.
            $existing->forceFill(['role' => 'admin', 'status' => 'active'])->save();

            ActivityLog::create([
                'user_id' => $existing->id,
                'action' => 'admin_promoted',
                'subject_type' => 'user',
                'subject_id' => $existing->id,
                'ip_address' => null,
            ]);

            $this->command?->info("Existing user {$email} is now an administrator (password unchanged).");

            return;
        }

        $admin = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password, // hashed automatically by the model
        ]);

        // role and status are not fillable on purpose, so we set them here,
        // in trusted server code, with forceFill.
        $admin->forceFill(['role' => 'admin', 'status' => 'active'])->save();

        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'admin_created',
            'subject_type' => 'user',
            'subject_id' => $admin->id,
            'ip_address' => null,
        ]);

        $this->command?->info("Administrator {$email} created.");
    }
}
