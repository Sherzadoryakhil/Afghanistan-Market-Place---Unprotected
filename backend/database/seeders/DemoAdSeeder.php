<?php

namespace Database\Seeders;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates sample ads so you can see the marketplace working.
 * Run on purpose:  php artisan db:seed --class=DemoAdSeeder
 * Works only in the local environment (APP_ENV=local).
 */
class DemoAdSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isLocal()) {
            $this->command?->error('Demo data can only be created when APP_ENV=local.');

            return;
        }

        $seller = User::firstOrCreate(
            ['email' => 'demo.seller@example.test'],
            [
                'name' => 'Demo Seller',
                // Random: nobody can log in as this account, and no password exists to leak.
                'password' => Str::random(32).'aA1',
            ]
        );

        if ($seller->advertisements()->exists()) {
            $this->command?->info('Demo ads already exist. Nothing to do.');

            return;
        }

        Advertisement::factory()->count(15)->create(['user_id' => $seller->id]);

        $this->command?->info('15 demo product ads created for demo.seller@example.test.');
    }
}
