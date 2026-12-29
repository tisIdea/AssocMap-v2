<?php

namespace App\Support;

use Dotenv\Dotenv;
use Dotenv\Exception\InvalidFileException;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use RuntimeException;
use Symfony\Component\Console\Input\ArgvInput;

final class DevelopmentEnvironment
{
    private const CACHE_KINDS = ['CONFIG', 'ROUTES', 'EVENTS', 'SERVICES', 'PACKAGES'];

    private const PORTS = ['supabase' => 8000, 'disposable' => 8001];

    public static function configure(Application $app): void
    {
        $app['events']->listen(CommandStarting::class, static function (CommandStarting $event) use ($app): void {
            if (! in_array($event->command, ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'db:wipe'], true)) {
                return;
            }

            if (! $app->environment('testing') || $app->configurationIsCached()) {
                throw new RuntimeException('Database resets require an uncached, isolated test environment.');
            }

            $config = $app['config'];
            $name = $event->input->getParameterOption('--database') ?: $config->get('database.default');
            if (! in_array($name, ['sqlite', 'pgsql'], true) || $name !== $config->get('database.default')) {
                throw new RuntimeException('Database resets cannot switch connections.');
            }
            TestDatabaseTarget::assertDisposable($config->get("database.connections.{$name}", []));
        });

        $profile = self::profile($app);
        if ($profile === null) {
            $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
                $db = $app['config']->get('database.connections.pgsql');
                if ($app['config']->get('database.default') !== 'pgsql' || ! $db) {
                    return;
                }
                $login = explode('.', (string) $db['username'])[0];
                if (in_array($login, ['assocmap_web', 'assocmap_worker'], true)
                    && (filled($db['url']) || ($db['host'] !== '127.0.0.1'
                        && ($db['sslmode'] !== 'verify-full' || ! is_readable((string) $db['sslrootcert']))))) {
                    throw new RuntimeException('Restricted PostgreSQL profiles require discrete connection settings and verified hosted TLS.');
                }
            });
            if (getenv('RAILWAY_ENVIRONMENT_ID')) {
                self::isolateCaches('railway-'.hash('sha256', getenv('RAILWAY_ENVIRONMENT_ID').'|'.getenv('DB_USERNAME')));
            }

            return;
        }

        // config:cache boots a second application in the same process.
        static $selected = null;
        if ($selected !== $profile) {
            self::rejectOverrides($app, $profile);
            $selected = $profile;
        }
        if ($profile === 'owner') {
            self::owner($app);

            return;
        }

        $path = $app->basePath('.env.'.$profile);
        if (! is_readable($path) || (isset(self::PORTS[$profile]) && is_file($app->publicPath('hot')))) {
            throw new RuntimeException('Named development requires its environment file and built assets without public/hot.');
        }
        self::isolateCaches($profile);
        if ($app->configurationIsCached()) {
            // serve forwards this to its PHP child even when Laravel skips dotenv.
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $profile;
        }
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app) use ($path, $profile): void {
            $config = $app['config'];
            $digest = hash_file('sha256', $path);
            if ($config->get('app.env') !== $profile || ($app->configurationIsCached() && $config->get('app.profile_digest') !== $digest)) {
                throw new RuntimeException('Profile changed. Remove its stale bootstrap/cache/config file before restarting.');
            }
            $config->set('app.profile_digest', $digest);
            if ($profile === 'worker') {
                self::validateConnection('assocmap_worker');

                return;
            }
            $config->set('session.encrypt', true);
            self::validate($profile);
        });
        if ($profile === 'worker') {
            return;
        }
        $app->instance('development.profile', $profile);
        if ($profile === 'supabase') {
            $app->useStoragePath($app->basePath('storage/development/supabase'));
            $files = new Filesystem;
            foreach (['framework/views', 'framework/sessions', 'framework/cache/data', 'app/private', 'logs'] as $directory) {
                $files->ensureDirectoryExists($app->storagePath($directory), 0700);
            }
        }

        $app['events']->listen(CommandStarting::class, static function (CommandStarting $event) use ($profile): void {
            if ($event->command === 'serve' && ($event->input->getOption('host') !== '127.0.0.1'
                || (string) $event->input->getOption('port') !== (string) self::PORTS[$profile]
                || $event->input->getOption('no-reload'))) {
                throw new RuntimeException('Use the documented loopback port and default environment reload for this profile.');
            }
        });
    }

    private static function isolateCaches(string $profile): void
    {
        foreach (self::CACHE_KINDS as $kind) {
            $key = 'APP_'.$kind.'_CACHE';
            $_ENV[$key] = $_SERVER[$key] = 'bootstrap/cache/'.strtolower($kind).'-'.$profile.'.php';
        }
    }

    private static function owner(Application $app): void
    {
        $directory = realpath((string) getenv('ASSOCMAP_OWNER_DIR'));
        $input = new ArgvInput;
        // Only an explicit administrative CLI invocation can read the external owner file.
        if (! getenv('ASSOCMAP_OWNER_DIR') || ! $directory || ! is_readable($directory.'/.env.owner')
            || str_starts_with(strtolower($directory.DIRECTORY_SEPARATOR), strtolower($app->basePath().DIRECTORY_SEPARATOR))
            || $input->getParameterOption('--env') !== 'owner'
            || ! in_array($input->getFirstArgument(), ['migrate', 'migrate:status', 'db:show', 'db:table', 'db:seed', 'assocmap:first-admin'], true)
            || getenv('RAILWAY_ENVIRONMENT_ID')) {
            throw new RuntimeException('Owner credentials require a private directory and explicit Artisan database administration.');
        }
        self::isolateCaches('owner');
        $app->useEnvironmentPath($directory);
        if ($app->configurationIsCached()) {
            throw new RuntimeException('Owner configuration must never be cached.');
        }
        $app->afterBootstrapping(LoadConfiguration::class, static function (Application $app): void {
            if ($app->environmentFile() !== '.env.owner' || config('app.env') !== 'production') {
                throw new RuntimeException('Owner operations require the production confirmation environment.');
            }
            self::validateConnection(null);
        });
        $app->booted(static function (Application $app): void {
            $db = $app['config']->get('database.connections.pgsql');
            $target = $app['db']->selectOne(<<<'SQL'
                SELECT current_database() AS db, current_user AS login, session_user AS original_login,
                       current_schema() AS active_schema, pg_get_userbyid(nspowner) AS owner
                FROM pg_namespace WHERE nspname = 'assocmap'
                SQL);
            $login = explode('.', (string) $db['username'])[0];
            if (! $target || [$target->db, $target->login, $target->original_login, $target->active_schema, $target->owner]
                !== [$db['database'], $login, $login, 'assocmap', $login]) {
                throw new RuntimeException('Verify the owner identity and run the PostgreSQL bootstrap before migration.');
            }
        });
    }

    private static function validateConnection(?string $role): void
    {
        $db = config('database.connections.pgsql');
        $login = explode('.', (string) $db['username'])[0];
        if (str_ends_with((string) $db['host'], '.pooler.supabase.com')) {
            $target = self::supabaseTarget($db, $login);
            if ([$db['host'], $db['port'], $db['database'], $db['username'], $db['sslmode'], $db['search_path']] !== $target) {
                throw new RuntimeException('Unexpected Supabase connection.');
            }
        }
        if (config('database.default') !== 'pgsql' || filled($db['url']) || blank($db['password'])
            || blank($db['database']) || blank($login) || blank($db['host']) || blank($db['port'])
            || ($role && ($db['search_path'] !== 'assocmap, pg_temp' || config('queue.default') !== 'database'
                || filled(config('queue.connections.database.connection')) || blank(config('queue.connections.database.queue'))))
            || ($role ? $login !== $role : in_array($login, ['assocmap_web', 'assocmap_worker'], true))
            || ($db['host'] !== '127.0.0.1' && ($db['sslmode'] !== 'verify-full' || ! is_readable((string) $db['sslrootcert'])))) {
            throw new RuntimeException('Invalid database identity, credentials or TLS settings.');
        }
    }

    private static function profile(Application $app): ?string
    {
        if (getenv('APP_ENV') === 'owner' || (PHP_SAPI !== 'cli' && (getenv('ASSOCMAP_OWNER_DIR') || getenv('APP_ENV') === 'worker'))) {
            throw new RuntimeException('Never supply administration or worker settings to the web server.');
        }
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

        if (getenv('ASSOCMAP_OWNER_DIR') && $name !== 'owner') {
            throw new RuntimeException('Remove the owner directory from runtime shells.');
        }

        return in_array($name, ['owner', 'worker'], true) || isset(self::PORTS[$name]) ? $name : null;
    }

    private static function rejectOverrides(Application $app, string $profile): void
    {
        // queue:listen passes its environment to each queue:work child.
        $worker = $app->basePath('.env.worker');
        $allowed = [];
        if ($profile === 'worker' && is_readable($worker)) {
            try {
                $allowed = Dotenv::parse(file_get_contents($worker));
            } catch (InvalidFileException) {
                throw new RuntimeException('Invalid worker environment file.');
            }
            foreach (self::CACHE_KINDS as $kind) {
                $allowed['APP_'.$kind.'_CACHE'] = 'bootstrap/cache/'.strtolower($kind).'-worker.php';
            }
        }
        foreach (getenv() + $_ENV + $_SERVER as $key => $value) {
            if (($key === 'APP_ENV' && $value === $profile) || (isset($allowed[$key]) && $allowed[$key] === $value)) {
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
        $generatingKey = ! $hosted && PHP_SAPI === 'cli' && (new ArgvInput)->getFirstArgument() === 'key:generate';
        $validTarget = $hosted
            ? [$db['host'], $db['port'], $db['database'], $db['username'], $db['sslmode'], $db['search_path']] === self::supabaseTarget($db)
            : TestDatabaseTarget::isLocalPostgres($db) && filled($db['username']);
        if (! $validTarget || (! $generatingKey && blank(config('app.key')))
            || config('database.default') !== 'pgsql' || filled($db['url']) || blank($db['password'])) {
            throw new RuntimeException('Unexpected development database target or credentials.');
        }

        if (! $hosted) {
            config(['database.connections' => ['pgsql' => $db]]);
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
        if ($hosted) {
            $expected['queue.connections.database.connection'] = null;
            $expected['queue.connections.database.table'] = 'jobs';
        }
        foreach ($expected as $key => $value) {
            if (config($key) !== $value) {
                throw new RuntimeException("Unsafe development setting: {$key}.");
            }
        }
    }

    private static function supabaseTarget(array $db, string $login = 'assocmap_web'): array
    {
        $host = config('database.supabase.host');
        $project = config('database.supabase.project');
        if (! preg_match('/\A[a-z0-9-]+\.pooler\.supabase\.com\z/', (string) $host)
            || ! preg_match('/\A[a-z0-9]{20}\z/', (string) $project)
            || ! is_readable((string) $db['sslrootcert'])
            || hash_file('sha256', $db['sslrootcert']) !== config('database.supabase.ca_sha256')) {
            throw new RuntimeException('Verify the Supabase project, pooler and trusted root certificate.');
        }

        return [$host, '5432', 'postgres', $login.'.'.$project, 'verify-full', in_array($login, ['assocmap_web', 'assocmap_worker'], true) ? 'assocmap, pg_temp' : 'assocmap'];
    }
}
