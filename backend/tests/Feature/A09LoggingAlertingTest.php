<?php

namespace Tests\Feature\Security;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Phase 17, Task 5c: OWASP Top 10:2025 A09 "Security Logging & Alerting Failures".
 * Logging = writing down what happened. Alerting = somebody gets told when it
 * looks like an attack. We had the first (activity_logs); this task adds the second.
 */
class A09LoggingAlertingTest extends TestCase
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

    public function test_security_events_are_written_down_with_the_address_of_the_caller(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Wrong-Secret-999'])->assertStatus(422);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'password'])->assertOk();

        $this->actingAs($user)->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'BrandNew123',
            'password_confirmation' => 'BrandNew123',
        ])->assertNoContent();

        foreach (['login_failed', 'login_success', 'password_changed'] as $action) {
            $row = ActivityLog::query()->where('action', $action)->latest('id')->first();

            $this->assertNotNull($row, "No log row for $action");
            $this->assertNotNull($row->ip_address, "$action has no IP address");
        }
    }

    public function test_attack_the_logs_never_contain_passwords(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Wrong-Secret-999']);
        $this->actingAs($user)->putJson('/api/profile/password', [
            'current_password' => 'password',
            'password' => 'BrandNew123',
            'password_confirmation' => 'BrandNew123',
        ]);

        $dump = ActivityLog::query()->get()->toJson();

        foreach (['Wrong-Secret-999', 'BrandNew123', 'password"'] as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_a_lockout_raises_an_alert_in_the_application_log(): void
    {
        Log::spy();
        $user = User::factory()->create();

        for ($i = 1; $i <= 6; $i++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message) => str_contains((string) $message, 'Security alert: login lockout'))
            ->atLeast()->once();
    }

    public function test_the_alert_does_not_contain_the_email_address(): void
    {
        Log::spy();
        $user = User::factory()->create(['email' => 'private.person@example.com']);

        for ($i = 1; $i <= 6; $i++) {
            $this->postJson('/api/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        Log::shouldHaveReceived('warning')
            ->withArgs(fn ($message, $context = []) => ! str_contains(json_encode([$message, $context]), 'private.person@example.com'))
            ->atLeast()->once();
    }

    public function test_the_security_report_flags_an_address_with_many_failed_logins(): void
    {
        ActivityLog::query()->delete(); // rolled back after the test

        foreach (range(1, 12) as $i) {
            ActivityLog::create(['action' => 'login_failed', 'ip_address' => '203.0.113.7']);
        }
        ActivityLog::create(['action' => 'login_failed', 'ip_address' => '198.51.100.2']);

        Artisan::call('security:report', ['--hours' => 24]);
        $output = Artisan::output();

        $this->assertStringContainsString('ALERT', $output);
        $this->assertStringContainsString('203.0.113.7', $output);
        $this->assertStringContainsString('login_failed', $output);
    }

    public function test_the_security_report_is_quiet_when_nothing_suspicious_happened(): void
    {
        ActivityLog::query()->delete();
        ActivityLog::create(['action' => 'login_failed', 'ip_address' => '198.51.100.2']);

        Artisan::call('security:report', ['--hours' => 24]);

        $this->assertStringNotContainsString('ALERT', Artisan::output());
    }
}
