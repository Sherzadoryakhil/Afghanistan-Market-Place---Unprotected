<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Guards config/marketplace.php. It once lost its 'admin' part when the
 * Phase 17 limits were added (found in Phase 18). These tests fail if either
 * part is ever removed again.
 */
class MarketplaceConfigTest extends TestCase
{
    public function test_admin_settings_exist_for_the_admin_seeder(): void
    {
        $admin = config('marketplace.admin');

        $this->assertIsArray($admin, 'config/marketplace.php must keep its "admin" section.');
        $this->assertArrayHasKey('name', $admin);
        $this->assertArrayHasKey('email', $admin);
        $this->assertArrayHasKey('password', $admin);
    }

    public function test_business_limits_exist_and_are_positive_numbers(): void
    {
        $ads = config('marketplace.max_active_ads_per_user');
        $conversations = config('marketplace.max_new_conversations_per_day');

        $this->assertIsInt($ads);
        $this->assertGreaterThan(0, $ads);
        $this->assertIsInt($conversations);
        $this->assertGreaterThan(0, $conversations);
    }
}
