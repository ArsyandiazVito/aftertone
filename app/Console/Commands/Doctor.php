<?php

namespace App\Console\Commands;

use App\Models\Track;
use App\Models\User;
use App\Services\YouTube;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Readiness and security checks. START-AFTERTONE runs this with --public
 * before anything is exposed through Cloudflare Tunnel.
 */
class Doctor extends Command
{
    protected $signature = 'aftertone:doctor
        {--public : Also require the checks needed before exposing the app to the internet}
        {--json : Machine-readable output for the launcher}';

    protected $description = 'Check that AFTERTONE is ready (and safe) to run';

    private array $checks = [];

    public function handle(): int
    {
        $public = (bool) $this->option('public');

        // PHP & extensions
        $this->add('php', version_compare(PHP_VERSION, '8.2.0', '>=') ? 'ok' : 'fail', 'PHP '.PHP_VERSION, 'Install PHP 8.2 or newer (Laragon: right-click → PHP → Version).');
        foreach (['pdo_mysql' => 'fail', 'mbstring' => 'fail', 'openssl' => 'fail', 'fileinfo' => 'fail', 'tokenizer' => 'fail', 'gd' => 'warn', 'curl' => 'warn'] as $ext => $level) {
            if (! extension_loaded($ext)) {
                $this->add("ext_{$ext}", $level, "PHP extension {$ext} is missing", "Enable {$ext} in php.ini (Laragon: right-click → PHP → Extensions → {$ext}).");
            }
        }

        // Application key & debug
        $this->add('app_key', config('app.key') ? 'ok' : 'fail', config('app.key') ? 'APP_KEY is set' : 'APP_KEY is empty', 'Run: php artisan key:generate');
        $debug = (bool) config('app.debug');
        $this->add('debug', $debug ? ($public ? 'fail' : 'warn') : 'ok', $debug ? 'APP_DEBUG is ON (would leak stack traces and secrets)' : 'APP_DEBUG is off', 'Set APP_DEBUG=false in .env');

        if (app()->configurationIsCached()) {
            $this->add('config_cache', 'warn', 'Configuration is cached; .env changes are ignored', 'Run: php artisan config:clear');
        }

        // Files that must never be public
        $publicDir = realpath(public_path());
        foreach (['.env', '.env.example', 'composer.json', 'artisan'] as $f) {
            if (is_file(public_path($f))) {
                $this->add("public_{$f}", 'fail', "public/{$f} exists and would be downloadable", "Delete public/{$f}");
            }
        }
        $stray = array_values(array_filter(glob(public_path('*.php')) ?: [], fn ($f) => basename($f) !== 'index.php'));
        if ($stray) {
            $this->add('public_php', $public ? 'fail' : 'warn', 'Extra PHP files in public/: '.implode(', ', array_map('basename', $stray)), 'Remove them (e.g. phpinfo files) before going public');
        }
        $music = realpath(config('aftertone.music_path')) ?: config('aftertone.music_path');
        if ($publicDir && str_starts_with((string) $music, $publicDir.DIRECTORY_SEPARATOR)) {
            $this->add('music_public', 'fail', 'The music folder is inside public/ and could be downloaded without login', 'Move it and set AFTERTONE_MUSIC_PATH outside public/');
        }

        // Writable folders
        foreach (['storage' => storage_path(), 'storage/framework/sessions' => storage_path('framework'), 'bootstrap/cache' => base_path('bootstrap/cache')] as $label => $dir) {
            if (! is_dir($dir) || ! is_writable($dir)) {
                $this->add('writable_'.$label, 'fail', "{$label} is not writable", "Give write permission to {$label}");
            }
        }

        // Database
        $dbOk = false;
        try {
            DB::connection()->getPdo();
            $dbOk = true;
            $this->add('database', 'ok', 'Database connected ('.config('database.default').')', '');
        } catch (\Throwable $e) {
            $msg = $e->getMessage();
            $fix = str_contains($msg, '2002') || str_contains($msg, 'refused')
                ? 'MySQL is not running: open Laragon and click "Start All".'
                : (str_contains($msg, '1049') ? 'Database does not exist: mysql -u root -e "CREATE DATABASE aftertone"' : 'Check DB_* values in .env, then: php artisan config:clear');
            $this->add('database', 'fail', 'Database unreachable: '.mb_substr($msg, 0, 160), $fix);
        }
        $host = (string) config('database.connections.'.config('database.default').'.host');
        if ($host && ! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)) {
            $this->add('db_host', 'warn', "Database host is {$host} (not local)", 'Make sure that database port is not reachable from the internet');
        }

        if ($dbOk) {
            try {
                $migrator = app('migrator');
                $files = $migrator->getMigrationFiles([database_path('migrations')]);
                $ran = $migrator->getRepository()->repositoryExists() ? $migrator->getRepository()->getRan() : [];
                $pending = array_values(array_diff(array_keys($files), $ran));
                $this->add('migrations', $pending ? 'warn' : 'ok', $pending ? count($pending).' migration(s) pending' : 'Database schema is up to date', 'Run: php artisan migrate --force', ['pending' => count($pending)]);

                if (\Illuminate\Support\Facades\Schema::hasTable('users')) {
                    $admins = User::where('role', 'admin')->count();
                    $this->add('admin', $admins ? 'ok' : ($public ? 'fail' : 'warn'), $admins ? "{$admins} administrator account(s)" : 'No administrator exists yet', 'Run: php artisan aftertone:make-admin  (otherwise a stranger could claim the first account)', ['admins' => $admins]);
                }
                if (\Illuminate\Support\Facades\Schema::hasTable('tracks')) {
                    $tracks = Track::visible()->count();
                    $this->add('library', $tracks ? 'ok' : 'warn', $tracks ? "{$tracks} playable track(s)" : 'The music library is empty', 'Put music in storage/app/music and run: php artisan aftertone:scan');
                }
            } catch (\Throwable $e) {
                $this->add('migrations', 'warn', 'Could not inspect migrations: '.mb_substr($e->getMessage(), 0, 120), 'Run: php artisan migrate --force');
            }
        }

        // Informational
        $this->add('mail', 'info', 'Mail driver: '.config('mail.default').(config('mail.default') === 'log' ? ' (password-reset emails go to storage/logs/laravel.log)' : ''), '');
        try {
            $this->add('youtube', 'info', YouTube::enabled() ? (YouTube::key() ? 'YouTube: search + links' : 'YouTube: links only (no API key)') : 'YouTube: off', '');
        } catch (\Throwable) {
            // site_settings table may not exist yet
        }

        $failed = collect($this->checks)->where('status', 'fail')->count();

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => $failed === 0,
                'failed' => $failed,
                'debug' => $debug,
                'php' => PHP_VERSION,
                'checks' => $this->checks,
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

            return $failed ? self::FAILURE : self::SUCCESS;
        }

        foreach ($this->checks as $c) {
            $tag = ['ok' => '<fg=green>  OK  </>', 'warn' => '<fg=yellow> WARN </>', 'fail' => '<fg=red> FAIL </>', 'info' => '<fg=cyan> INFO </>'][$c['status']];
            $this->line("[{$tag}] {$c['message']}");
            if ($c['status'] !== 'ok' && $c['status'] !== 'info' && $c['fix']) {
                $this->line("         → {$c['fix']}");
            }
        }
        $this->newLine();
        $failed ? $this->error("{$failed} problem(s) must be fixed.") : $this->info('AFTERTONE is ready.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function add(string $key, string $status, string $message, string $fix, array $extra = []): void
    {
        $this->checks[] = array_merge(['key' => $key, 'status' => $status, 'message' => $message, 'fix' => $fix], $extra);
    }
}
