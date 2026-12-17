<?php

/*
|--------------------------------------------------------------------------
| Marketplace settings
|--------------------------------------------------------------------------
| Values come from the .env file, never from the code. Reading them through
| config() (not env() directly) keeps working when Laravel caches its config.
|
| This file has TWO parts:
|   1. 'admin'  : used only by  php artisan db:seed --class=AdminSeeder   (Phase 7)
|   2. limits   : business limits we chose ourselves, D-17 and D-18       (Phase 17)
|
| Phase 18 fix: the Phase 17 Task 6 version of this file contained only part 2
| and silently removed part 1, so AdminSeeder could no longer find the admin
| settings. This version contains both.
*/

return [

    // 1. Used only by: php artisan db:seed --class=AdminSeeder
    'admin' => [
        'name' => env('ADMIN_NAME', 'Administrator'),
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    // 2a. D-17: active ads one account may have at the same time.
    'max_active_ads_per_user' => (int) env('MAX_ACTIVE_ADS', 50),

    // 2b. D-18: NEW conversations one account may start in any 24 hours.
    'max_new_conversations_per_day' => (int) env('MAX_NEW_CONVERSATIONS_PER_DAY', 50),
];
