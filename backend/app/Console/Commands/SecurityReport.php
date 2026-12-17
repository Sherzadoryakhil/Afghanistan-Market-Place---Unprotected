<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use Illuminate\Console\Command;

/**
 * php artisan security:report [--hours=24]
 *
 * Reads the audit trail (activity_logs) and prints what a security person
 * wants to see first. Prints "ALERT" lines when one address looks like an
 * attacker. Run it by hand, or let a scheduled task e-mail the output.
 */
class SecurityReport extends Command
{
    protected $signature = 'security:report {--hours=24 : How many hours back to look}';

    protected $description = 'Summarise security events from the audit trail and flag suspicious addresses';

    /** Failed or blocked attempts from one address that count as suspicious. */
    private const ALERT_AT = 10;

    private const WATCHED = [
        'login_failed',
        'login_throttled',
        'login_blocked_account',
        'request_blocked_inactive_account',
        'user_registered',
        'password_changed',
        'admin_user_suspended',
        'admin_user_blocked',
        'admin_user_activated',
        'admin_ad_removed',
    ];

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $since = now()->subHours($hours);

        $this->info("Security report: last {$hours} hour(s)");

        $counts = ActivityLog::query()
            ->where('created_at', '>=', $since)
            ->whereIn('action', self::WATCHED)
            ->selectRaw('action, count(*) as total')
            ->groupBy('action')
            ->pluck('total', 'action');

        $this->table(
            ['event', 'count'],
            collect(self::WATCHED)->map(fn ($action) => [$action, (int) ($counts[$action] ?? 0)])->all()
        );

        $suspicious = ActivityLog::query()
            ->where('created_at', '>=', $since)
            ->whereIn('action', ['login_failed', 'login_throttled', 'login_blocked_account'])
            ->whereNotNull('ip_address')
            ->selectRaw('ip_address, count(*) as total')
            ->groupBy('ip_address')
            ->havingRaw('count(*) >= ?', [self::ALERT_AT])
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        foreach ($suspicious as $row) {
            $this->warn("ALERT: {$row->ip_address} had {$row->total} failed or blocked logins (limit ".self::ALERT_AT.')');
        }

        if ($suspicious->isEmpty()) {
            $this->line('No address reached the alert limit.');
        }

        return self::SUCCESS;
    }
}
