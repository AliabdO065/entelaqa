<?php

namespace App\Console\Commands;

use App\Support\DatabaseCompatibility;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckProduction extends Command
{
    protected $signature = 'app:check-production {--database : Read MySQL version and pending migrations without changing records}';

    protected $description = 'Check local deployment prerequisites without displaying secrets or modifying configuration';

    public function handle(): int
    {
        $checks = [
            'Production environment' => app()->environment('production'),
            'Debug disabled' => ! config('app.debug'),
            'Independent secret application key' => filled(config('app.key')) && config('app.key') !== 'base64:MDEyMzQ1Njc4OWFiY2RlZjAxMjM0NTY3ODlhYmNkZWY=',
            'Canonical HTTPS URL' => parse_url(config('app.url'), PHP_URL_SCHEME) === 'https',
            'PHP 8.4 or newer' => PHP_VERSION_ID >= 80400,
            'Required runtime extensions' => collect(['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'dom', 'xml', 'ctype', 'session'])->every(fn ($e) => extension_loaded($e)),
            'MySQL selected' => config('database.default') === 'mysql',
            'Non-root database account configured' => filled(config('database.connections.mysql.username')) && strtolower(config('database.connections.mysql.username')) !== 'root',
            'Secure private session cookies' => config('session.secure') && config('session.http_only') && in_array(config('session.same_site'), ['lax', 'strict'], true),
            'Supported single-host session driver' => config('session.driver') === 'file',
            'File cache and synchronous queue' => config('cache.default') === 'file' && config('queue.default') === 'sync',
            'Demos disabled' => ! config('frontend.demo_enabled'),
            'Private Inertia recorder disabled' => ! config('inertia.devtools.enabled'),
            'Content security policy enabled' => (bool) config('security.csp'),
            'Production assets built; no Vite hot marker' => is_file(public_path('build/manifest.json')) && ! is_file(public_path('hot')),
            'Private runtime directories writable' => collect(['framework/sessions', 'framework/cache', 'framework/views', 'logs', 'app/private'])->every(fn ($p) => is_dir(storage_path($p)) && is_writable(storage_path($p))) && is_writable(base_path('bootstrap/cache')),
            'Initial plaintext credentials removed' => blank(config('initial-admin.password')) && blank(config('initial-workspace.password')),
        ];
        if ($this->option('database')) {
            try {
                $version = DB::selectOne('SELECT VERSION() AS version')->version;
                $checks['Supported server or explicit MariaDB hosting trial'] = DatabaseCompatibility::supported($version, (bool) config('database.allow_mariadb_trial'));
                if (DatabaseCompatibility::isMariaDb($version)) {
                    $this->warn('MariaDB hosting trial: migrations and workflows must be verified on this host before real use.');
                }
                $migrations = DB::table('migrations')->pluck('migration')->all();
                $checks['All application migrations applied'] = collect(glob(database_path('migrations/*.php')))->every(fn ($p) => in_array(pathinfo($p, PATHINFO_FILENAME), $migrations, true));
            } catch (\Throwable) {
                $checks['Database connection and migration metadata'] = false;
            }
        }
        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS' : 'FAIL').' '.$label);
        }
        $this->line('Manual gates: hosting HTTPS/proxy/web-root checks, scheduler, encrypted off-host backup and restore rehearsal, physical camera, agreed load and retention. This command does not certify deployment.');

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}
