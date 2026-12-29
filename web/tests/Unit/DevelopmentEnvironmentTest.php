<?php

namespace Tests\Unit;

use App\Support\DevelopmentEnvironment;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DevelopmentEnvironmentTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/assocmap-profile-'.bin2hex(random_bytes(8));
        mkdir($this->root, 0700);
        $_SERVER['argv'] = ['artisan', 'env', '--env=disposable'];
        foreach (array_keys(getenv() + $_ENV + $_SERVER) as $key) {
            if (preg_match('/^(APP_|DB_|PG[A-Z]|DATABASE_URL|LARAVEL_STORAGE_PATH|SESSION_|CACHE_|QUEUE_|MAIL_|LOG_|FILESYSTEM_|PRIVATE_UPLOADS_|TEXTBEE_|RESEND_|R2_|SUPABASE_|VIEW_COMPILED_PATH|SERVER_HOST)/i', $key)) {
                putenv($key);
                unset($_ENV[$key], $_SERVER[$key]);
            }
        }
    }

    protected function tearDown(): void
    {
        foreach (['.env', '.env.disposable', '.env.supabase', 'synthetic.crt', 'bootstrap/cache/config.php'] as $file) {
            if (is_file($this->root.'/'.$file)) {
                unlink($this->root.'/'.$file);
            }
        }
        if (is_dir($this->root.'/storage')) {
            (new Filesystem)->deleteDirectory($this->root.'/storage');
        }
        if (is_dir($this->root.'/bootstrap/cache')) {
            rmdir($this->root.'/bootstrap/cache');
            rmdir($this->root.'/bootstrap');
        }
        if (is_dir($this->root.'/admin')) {
            unlink($this->root.'/admin/.env.owner');
            rmdir($this->root.'/admin');
        }
        rmdir($this->root);
    }

    public function test_missing_file_does_not_load_default_credentials(): void
    {
        file_put_contents($this->root.'/.env', 'APP_ENV=local');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('requires its environment file');
        DevelopmentEnvironment::configure(new Application($this->root));
    }

    public function test_named_configuration_ignores_the_default_cache(): void
    {
        touch($this->root.'/.env.disposable');
        mkdir($this->root.'/bootstrap/cache', 0700, true);
        touch($this->root.'/bootstrap/cache/config.php');
        $app = new Application($this->root);
        DevelopmentEnvironment::configure($app);
        self::assertFalse($app->configurationIsCached());
        self::assertSame('config-disposable.php', basename($app->getCachedConfigPath()));
    }

    #[DataProvider('runtimeCommands')]
    public function test_runtime_cannot_select_owner_credentials(string $command): void
    {
        mkdir($this->root.'/admin');
        touch($this->root.'/admin/.env.owner');
        putenv('ASSOCMAP_OWNER_DIR='.$this->root.'/admin');
        $_SERVER['argv'] = ['artisan', $command, '--env=owner'];
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Owner credentials');
        DevelopmentEnvironment::configure(new Application($this->root.'/web'));
    }

    public static function runtimeCommands(): array
    {
        return [['serve'], ['queue:work'], ['queue:listen'], ['config:cache']];
    }

    #[DataProvider('overrides')]
    public function test_an_inherited_override_is_rejected(string $key): void
    {
        touch($this->root.'/.env.disposable');
        putenv($key.'=unexpected');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('inherited');
        DevelopmentEnvironment::configure(new Application($this->root));
    }

    public static function overrides(): array
    {
        return [['APP_CONFIG_CACHE'], ['DB_URL'], ['PGHOSTADDR'], ['PGSERVICE'], ['DB_HOST'], ['APP_ENV'], ['SESSION_COOKIE'], ['LARAVEL_STORAGE_PATH']];
    }

    public function test_disposable_mailpit_uses_only_its_loopback_transport(): void
    {
        $this->bootWithMailer('mailpit');
        self::assertSame('mailpit', config('mail.default'));
        self::assertSame([
            'transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1025, 'timeout' => 5,
        ], config('mail.mailers.mailpit'));
    }

    public function test_disposable_log_profile_remains_available(): void
    {
        $this->bootWithMailer('log');
        self::assertSame('log', config('mail.default'));
        self::assertNull(config('mail.mailers.mailpit'));
    }

    #[DataProvider('supabaseSettings')]
    public function test_supabase_accepts_only_the_web_login_and_dedicated_queue(array $overrides, ?string $error): void
    {
        $_SERVER['argv'] = ['artisan', 'db:show', '--env=supabase'];
        $ca = str_replace('\\', '/', $this->root.'/synthetic.crt');
        file_put_contents($ca, 'synthetic');
        $settings = $overrides + [
            'DB_USERNAME' => 'assocmap_web.aaaaaaaaaaaaaaaaaaaa', 'DB_SSLMODE' => 'verify-full',
            'DB_QUEUE' => 'assocmap_supabase_dev', 'SUPABASE_CA_SHA256' => hash_file('sha256', $ca),
        ];
        $lines = [
            'APP_ENV=supabase', 'APP_KEY=synthetic', 'APP_URL=http://127.0.0.1:8000', 'APP_DEBUG=false',
            'DB_CONNECTION=pgsql', 'DB_HOST=synthetic.pooler.supabase.com', 'DB_PORT=5432', 'DB_DATABASE=postgres',
            'DB_PASSWORD=synthetic', 'SUPABASE_POOLER_HOST=synthetic.pooler.supabase.com',
            'SUPABASE_PROJECT_REF=aaaaaaaaaaaaaaaaaaaa', "PGSSLROOTCERT=\"{$ca}\"",
            'SESSION_DRIVER=file', 'SESSION_COOKIE=assocmap_supabase_session', 'LOG_CHANNEL=single',
            'CACHE_STORE=file', 'QUEUE_CONNECTION=database', 'MAIL_MAILER=log',
        ];
        foreach ($settings as $key => $value) {
            $lines[] = "{$key}={$value}";
        }
        file_put_contents($this->root.'/.env.supabase', implode("\n", $lines));
        $app = new Application($this->root);
        $app->useConfigPath(dirname(__DIR__, 2).'/config');
        DevelopmentEnvironment::configure($app);
        if ($error !== null) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($error);
        }
        $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);
        self::assertSame('assocmap, pg_temp', config('database.connections.pgsql.search_path'));
        self::assertTrue(config('session.encrypt'));
    }

    public static function supabaseSettings(): array
    {
        return [
            'web' => [[], null],
            'owner' => [['DB_USERNAME' => 'postgres.aaaaaaaaaaaaaaaaaaaa'], 'database target'],
            'worker' => [['DB_USERNAME' => 'assocmap_worker.aaaaaaaaaaaaaaaaaaaa'], 'database target'],
            'unverified TLS' => [['DB_SSLMODE' => 'require'], 'database target'],
            'wrong CA' => [['SUPABASE_CA_SHA256' => 'invalid'], 'trusted root certificate'],
            'shared queue' => [['DB_QUEUE' => 'default'], 'database.queue'],
            'alternate connection' => [['DB_QUEUE_CONNECTION' => 'other'], 'database.connection'],
            'alternate table' => [['DB_QUEUE_TABLE' => 'other'], 'database.table'],
        ];
    }

    public function test_disposable_rejects_arbitrary_smtp(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsafe development setting: mail.default');
        $this->bootWithMailer('smtp');
    }

    public function test_sample_supports_one_local_login_and_key_generation(): void
    {
        $_SERVER['argv'] = ['artisan', 'key:generate', '--env=disposable'];
        $sample = file_get_contents(dirname(__DIR__, 2).'/.env.disposable.example');
        file_put_contents($this->root.'/.env.disposable', str_replace('DB_PASSWORD=', 'DB_PASSWORD=synthetic', $sample));
        $this->bootProfile();

        self::assertSame(['pgsql'], array_keys(config('database.connections')));
        self::assertSame('postgres', config('database.connections.pgsql.username'));
        self::assertSame('sync', config('queue.default'));
        self::assertSame('local', config('filesystems.private_uploads'));
    }

    #[DataProvider('localSettings')]
    public function test_disposable_database_boundaries(array $settings, bool $allowed): void
    {
        if (! $allowed) {
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('database target');
        }
        $this->bootWithMailer('log', $settings);
        self::assertSame($settings['DB_HOST'], config('database.connections.pgsql.host'));
    }

    public static function localSettings(): array
    {
        return [
            'custom local owner' => [['DB_HOST' => '::1', 'DB_PORT' => '5433', 'DB_USERNAME' => 'student', 'DB_DATABASE' => 'capstone_disposable'], true],
            'hosted' => [['DB_HOST' => 'db.synthetic.supabase.co'], false],
            'proxy URL' => [['DB_URL' => 'pgsql://remote/db'], false],
            'invalid port' => [['DB_PORT' => '65536'], false],
            'shared name' => [['DB_DATABASE' => 'postgres'], false],
            'empty key for ordinary command' => [['APP_KEY' => ''], false],
            'restricted worker' => [['DB_USERNAME' => 'assocmap_worker'], false],
        ];
    }

    #[DataProvider('resetCommands')]
    public function test_disposable_rejects_reset_commands_even_with_force(string $command): void
    {
        $app = $this->bootWithMailer('log');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Database resets require');
        $app['events']->dispatch(new CommandStarting($command, new ArrayInput(['--force' => true]), new NullOutput));
    }

    public function test_testing_environment_cannot_reset_a_hosted_connection(): void
    {
        $app = $this->bootWithMailer('log');
        $app->instance('env', 'testing');
        config(['database.connections.pgsql.host' => 'db.synthetic.supabase.co']);
        $_ENV['DB_TEST_DATABASE_NAME'] = 'assocmap_phase1_test';

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsafe test database');
        $app['events']->dispatch(new CommandStarting('db:wipe', new ArrayInput([]), new NullOutput));
    }

    public static function resetCommands(): array
    {
        return [['db:wipe'], ['migrate:fresh'], ['migrate:reset'], ['migrate:refresh'], ['migrate:rollback']];
    }

    private function bootWithMailer(string $mailer, array $settings = []): Application
    {
        $settings += [
            'APP_ENV' => 'disposable', 'APP_KEY' => 'synthetic', 'APP_URL' => 'http://127.0.0.1:8001', 'APP_DEBUG' => 'false',
            'DB_CONNECTION' => 'pgsql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '55433', 'DB_DATABASE' => 'assocmap_phase1_test',
            'DB_USERNAME' => 'assocmap_phase1_test', 'DB_PASSWORD' => 'synthetic', 'DB_SSLMODE' => 'disable',
            'SESSION_DRIVER' => 'file', 'SESSION_COOKIE' => 'assocmap_disposable_session', 'LOG_CHANNEL' => 'single',
            'CACHE_STORE' => 'file', 'QUEUE_CONNECTION' => 'sync', 'DB_QUEUE' => 'assocmap_disposable_dev',
            'MAIL_MAILER' => $mailer, 'MAIL_HOST' => 'external.invalid', 'MAIL_URL' => 'smtp://external.invalid:2525',
        ];
        $contents = '';
        foreach ($settings as $key => $value) {
            $contents .= "{$key}={$value}\n";
        }
        file_put_contents($this->root.'/.env.disposable', $contents);

        return $this->bootProfile();
    }

    private function bootProfile(): Application
    {
        $app = new Application($this->root);
        $app->useConfigPath(dirname(__DIR__, 2).'/config');
        DevelopmentEnvironment::configure($app);
        $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);

        return $app;
    }
}
