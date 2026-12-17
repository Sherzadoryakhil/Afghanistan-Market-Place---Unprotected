<?php

namespace App\Console\Commands;

use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Phase 15: checks that the backend is configured to work with the React
 * frontend (cookies, CORS, CSRF, storage, data). Run: php artisan phase15:check
 *
 * It reads settings and counts rows. It changes nothing and prints no secrets.
 */
class Phase15Check extends Command
{
    protected $signature = 'phase15:check';

    protected $description = 'Check that the backend is set up correctly for the React frontend';

    private const FRONTEND = 'http://localhost:5173';

    /** @var list<array{0: string, 1: string, 2: string}> */
    private array $rows = [];

    public function handle(): int
    {
        $this->checkApplication();
        $this->checkCookiesAndCors();
        $this->checkDatabase();
        $this->checkFilesAndPhp();

        $this->table(['Check', 'Result', 'Detail'], $this->rows);

        $fails = count(array_filter($this->rows, fn ($row) => $row[1] === 'FAIL'));
        $warns = count(array_filter($this->rows, fn ($row) => $row[1] === 'WARN'));

        $this->newLine();
        $this->line("FAIL: {$fails}   WARN: {$warns}   PASS: ".(count($this->rows) - $fails - $warns));

        return $fails === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function add(string $label, string $result, string $detail = ''): void
    {
        $this->rows[] = [$label, $result, $detail];
    }

    private function check(string $label, bool $ok, string $detail = '', string $failAs = 'FAIL'): void
    {
        $this->add($label, $ok ? 'PASS' : $failAs, $detail);
    }

    private function checkApplication(): void
    {
        $this->check('APP_KEY is set', filled(config('app.key')), 'run: php artisan key:generate');
        $this->check('APP_URL is http://localhost:8000', rtrim((string) config('app.url'), '/') === 'http://localhost:8000', 'now: '.config('app.url').' (photo links are built from this)');
        $this->add('APP_ENV', config('app.env') === 'local' ? 'PASS' : 'WARN', 'now: '.config('app.env'));
        $this->add('APP_DEBUG', config('app.debug') ? 'WARN' : 'PASS', config('app.debug') ? 'true: fine locally, MUST be false when deployed (Phase 17 checks leakage)' : 'false');
    }

    private function checkCookiesAndCors(): void
    {
        $stateful = (array) config('sanctum.stateful', []);
        $this->check('Sanctum treats localhost:5173 as the frontend', in_array('localhost:5173', $stateful, true), 'SANCTUM_STATEFUL_DOMAINS must contain localhost:5173');

        $paths = (array) config('cors.paths', []);
        $this->check('CORS covers api/*', in_array('api/*', $paths, true), 'config/cors.php paths');
        $this->check('CORS covers sanctum/csrf-cookie', in_array('sanctum/csrf-cookie', $paths, true), 'config/cors.php paths');

        $origins = (array) config('cors.allowed_origins', []);
        $this->check('CORS allows '.self::FRONTEND, in_array(self::FRONTEND, $origins, true), 'config/cors.php allowed_origins; never use "*" with cookies');
        $this->check('CORS supports credentials (cookies)', config('cors.supports_credentials') === true, 'config/cors.php supports_credentials must be true');

        $this->check('Session cookie is HttpOnly', config('session.http_only') === true, 'JavaScript must not be able to read the session');
        $this->check('Session cookie SameSite is lax or strict', in_array(config('session.same_site'), ['lax', 'strict'], true), 'now: '.var_export(config('session.same_site'), true));
        $this->add('Session cookie Secure flag', config('session.secure') ? 'PASS' : 'WARN', config('session.secure') ? 'on' : 'off: correct for http://localhost, must be ON with HTTPS in production (D-5)');
        $this->add('Session driver / cache driver', 'PASS', config('session.driver').' / '.config('cache.default').' (rate limits use the cache)');
    }

    private function checkDatabase(): void
    {
        try {
            DB::connection()->getPdo();
            $this->add('Database connection', 'PASS', config('database.default').' / '.DB::connection()->getDatabaseName());
        } catch (Throwable $e) {
            $this->add('Database connection', 'FAIL', 'cannot connect: '.class_basename($e));

            return;
        }

        $missing = array_filter(
            ['users', 'categories', 'locations', 'advertisements', 'ad_images', 'conversations', 'messages', 'activity_logs', 'sessions', 'personal_access_tokens'],
            fn ($table) => ! Schema::hasTable($table)
        );
        $this->check('All tables exist', $missing === [], $missing === [] ? '' : 'missing: '.implode(', ', $missing).' (run php artisan migrate)');

        if ($missing !== []) {
            return;
        }

        $this->check('Categories are seeded', Category::count() > 0, Category::where('type', 'product')->count().' product, '.Category::where('type', 'service')->count().' service');
        $this->check('Provinces are seeded', Location::count() > 0, Location::count().' provinces');
        $this->add('Administrator exists', User::where('role', 'admin')->where('status', 'active')->exists() ? 'PASS' : 'WARN', 'create one with php artisan db:seed --class=AdminSeeder');
        $this->add('Advertisements to look at', DB::table('advertisements')->count() > 0 ? 'PASS' : 'WARN', DB::table('advertisements')->count().' rows; demo data: php artisan db:seed --class=DemoAdSeeder');
    }

    private function checkFilesAndPhp(): void
    {
        $this->check('public/storage link exists', file_exists(public_path('storage')), 'run: php artisan storage:link (photos need it)');
        $this->check('storage/app/public is writable', is_writable(storage_path('app/public')), 'photos are saved here');
        $this->check('PHP extension gd', extension_loaded('gd'), 'needed to re-encode uploaded photos');
        $this->check('PHP extension fileinfo', extension_loaded('fileinfo'), 'needed to detect the real file type');
        $this->check('PHP extension intl', extension_loaded('intl'), 'needed by Laravel 12');
    }
}
