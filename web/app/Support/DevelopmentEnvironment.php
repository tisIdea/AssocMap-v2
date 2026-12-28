<?php

namespace App\Support;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;

final class DevelopmentEnvironment
{
    private const PORTS = ['supabase' => 8000, 'disposable' => 8001];

    public static function configure(Application $app): void
    {
        $profile = self::profile($app);
        if ($profile === null) {
            return;
        }

        $file = '.env.'.$profile;
        if (! is_readable($app->basePath($file)) || $app->configurationIsCached() || is_file($app->publicPath('hot'))) {
            throw new RuntimeException('Named development requires its environment file, uncached configuration and built assets without public/hot.');
        }

        self::rejectOverrides($profile);
        $app->instance('development.profile', $profile);
        if ($profile === 'supabase') {
            $app->useStoragePath($app->basePath('storage/development/supabase'));
            $files = new Filesystem;
            foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'app/private', 'logs'] as $directory) {
                $files->ensureDirectoryExists($app->storagePath($directory), 0700);
            }
        }

        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($file, $profile): void {
            if ($app->environmentFile() !== $file || $app->configurationIsCached()) {
                throw new RuntimeException('Unexpected development environment file or configuration cache.');
            }
            // Only the two named servers use encrypted session files. Other entry points keep their own settings.
            $app['config']->set('session.encrypt', true);
            self::validate($profile);
        });

        $app['events']->listen(CommandStarting::class, static function (CommandStarting $event) use ($profile): void {
            if (in_array($event->command, ['config:cache', 'optimize', 'queue:listen', 'queue:work'], true)
                || ($profile === 'supabase' && str_starts_with($event->command, 'migrate'))) {
                throw new RuntimeException('This command is unavailable in the named development environment.');
            }
            if ($event->command === 'serve' && ($event->input->getOption('host') !== '127.0.0.1'
                || (string) $event->input->getOption('port') !== (string) self::PORTS[$profile]
                || $event->input->getOption('no-reload'))) {
                throw new RuntimeException('Use the documented loopback port and default environment reload for this profile.');
            }
        });
    }

    private static function profile(Application $app): ?string
    {
        $configured = is_file($app->basePath('.env.supabase')) || is_file($app->basePath('.env.disposable'));
        if (PHP_SAPI === 'cli-server') {
            // Artisan forwards APP_ENV to its child. A port alone must never select credentials.
            $port = (int) $_SERVER['SERVER_PORT'];
            $name = getenv('APP_ENV');
            if (! in_array($port, self::PORTS, true) || (! $configured && ! isset(self::PORTS[$name]))) {
                return null;
            }
            if ((self::PORTS[$name] ?? null) !== $port || ($_SERVER['HTTP_HOST'] ?? '') !== "127.0.0.1:$port") {
                throw new RuntimeException('Development server environment or origin mismatch.');
            }

            return $name;
        }

        if (PHP_SAPI !== 'cli' || basename($_SERVER['argv'][0] ?? '') !== 'artisan') {
            return null;
        }

        $input = new ArgvInput;
        $name = $input->getParameterOption('--env', getenv('APP_ENV'));
        if ($configured && $input->getFirstArgument() === 'serve' && ! isset(self::PORTS[$name])
            && in_array((int) $input->getParameterOption('--port', 8000), self::PORTS, true)) {
            throw new RuntimeException('Specify --env=supabase or --env=disposable for these development ports.');
        }

        return isset(self::PORTS[$name]) ? $name : null;
    }

    private static function rejectOverrides(string $profile): void
    {
        foreach (getenv() + $_ENV + $_SERVER as $key => $value) {
            if ($key === 'APP_ENV' && $value === $profile) {
                continue;
            }
            if (preg_match('/^(APP_|DB_|DATABASE_URL|PG[A-Z]|LARAVEL_STORAGE_PATH|SUPABASE_|SESSION_|CACHE_|QUEUE_|MAIL_|LOG_|TEXTBEE_|RESEND_|R2_|FILESYSTEM_|PRIVATE_UPLOADS_|VIEW_COMPILED_PATH|SERVER_HOST)/i', $key)) {
                throw new RuntimeException('Remove inherited application or database settings before starting named development.');
            }
        }
    }

    private static function validate(string $profile): void
    {
        $hosted = $profile === 'supabase';
        $db = config('database.connections.pgsql');
        $target = $hosted ? self::supabaseTarget($db) : [
            '127.0.0.1', '55433', 'assocmap_phase1_test', 'assocmap_phase1_test', 'disable', 'assocmap',
        ];
        if (blank(config('app.key')) || config('database.default') !== 'pgsql' || filled($db['url']) || blank($db['password'])
            || [$db['host'], $db['port'], $db['database'], $db['username'], $db['sslmode'], $db['search_path']] !== $target) {
            throw new RuntimeException('Unexpected development database target or credentials.');
        }

        $mailpit = ! $hosted && config('mail.default') === 'mailpit';
        if ($mailpit) {
            // Never inherit an SMTP URL, credentials or a relay from another profile.
            config(['mail.mailers.mailpit' => [
                'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1025, 'timeout' => 5,
            ]]);
        }

        $expected = [
            'app.env' => $profile, 'app.url' => 'http://127.0.0.1:'.self::PORTS[$profile],
            'app.debug' => false, 'session.cookie' => "assocmap_{$profile}_session",
            'session.driver' => 'file', 'session.http_only' => true, 'session.domain' => null,
            'cache.default' => 'file', 'cache.limiter' => null, 'logging.default' => 'single',
            'filesystems.default' => 'local', 'filesystems.private_uploads' => 'local',
            'queue.default' => $hosted ? 'database' : 'sync',
            'queue.connections.database.queue' => "assocmap_{$profile}_dev",
            'mail.default' => $mailpit ? 'mailpit' : 'log', 'services.textbee.key' => null, 'services.resend.key' => null,
        ];
        foreach ($expected as $key => $value) {
            if (config($key) !== $value) {
                throw new RuntimeException("Unsafe development setting: {$key}.");
            }
        }
    }

    private static function supabaseTarget(array $db): array
    {
        $host = env('SUPABASE_POOLER_HOST');
        $project = env('SUPABASE_PROJECT_REF');
        if (! preg_match('/\A[a-z0-9-]+\.pooler\.supabase\.com\z/', (string) $host)
            || ! preg_match('/\A[a-z0-9]{20}\z/', (string) $project)
            || ! is_readable((string) $db['sslrootcert'])
            || hash_file('sha256', $db['sslrootcert']) !== env('SUPABASE_CA_SHA256')) {
            throw new RuntimeException('Verify the Supabase project, pooler and trusted root certificate.');
        }

        return [$host, '5432', 'postgres', 'assocmap_web.'.$project, 'verify-full', 'assocmap, pg_temp'];
    }
}
