<?php

namespace Tests\Unit;

use App\Support\DevelopmentEnvironment;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use RuntimeException;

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
        foreach (['.env', '.env.disposable', 'bootstrap/cache/config.php'] as $file) {
            if (is_file($this->root.'/'.$file)) {
                unlink($this->root.'/'.$file);
            }
        }
        if (is_dir($this->root.'/bootstrap/cache')) {
            rmdir($this->root.'/bootstrap/cache');
            rmdir($this->root.'/bootstrap');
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

    public function test_shared_configuration_is_refused_before_loading_it(): void
    {
        touch($this->root.'/.env.disposable');
        mkdir($this->root.'/bootstrap/cache', 0700, true);
        touch($this->root.'/bootstrap/cache/config.php');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('uncached configuration');
        DevelopmentEnvironment::configure(new Application($this->root));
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
        return [['DB_URL'], ['PGHOSTADDR'], ['PGSERVICE'], ['DB_HOST'], ['APP_ENV'], ['SESSION_COOKIE'], ['LARAVEL_STORAGE_PATH']];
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

    public function test_disposable_rejects_arbitrary_smtp(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsafe development setting: mail.default');
        $this->bootWithMailer('smtp');
    }

    private function bootWithMailer(string $mailer): void
    {
        file_put_contents($this->root.'/.env.disposable', implode("\n", [
            'APP_ENV=disposable', 'APP_KEY=synthetic', 'APP_URL=http://127.0.0.1:8001', 'APP_DEBUG=false',
            'DB_CONNECTION=pgsql', 'DB_HOST=127.0.0.1', 'DB_PORT=55433', 'DB_DATABASE=assocmap_phase1_test',
            'DB_USERNAME=assocmap_phase1_test', 'DB_PASSWORD=synthetic', 'DB_SSLMODE=disable',
            'SESSION_DRIVER=file', 'SESSION_COOKIE=assocmap_disposable_session', 'LOG_CHANNEL=single',
            'CACHE_STORE=file', 'QUEUE_CONNECTION=sync', 'DB_QUEUE=assocmap_disposable_dev',
            "MAIL_MAILER={$mailer}", 'MAIL_HOST=external.invalid', 'MAIL_URL=smtp://external.invalid:2525',
        ]));
        $app = new Application($this->root);
        $app->useConfigPath(dirname(__DIR__, 2).'/config');
        DevelopmentEnvironment::configure($app);
        $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);
    }

    public function test_a_wrong_database_in_the_file_is_refused_before_providers_boot(): void
    {
        file_put_contents($this->root.'/.env.disposable', implode("\n", [
            'APP_ENV=disposable', 'APP_KEY=synthetic', 'DB_CONNECTION=pgsql', 'DB_HOST=127.0.0.1',
            'DB_PORT=55433', 'DB_DATABASE=other', 'DB_USERNAME=assocmap_phase1_test',
            'DB_PASSWORD=synthetic', 'DB_SSLMODE=disable',
        ]));
        $app = new Application($this->root);
        $app->useConfigPath(dirname(__DIR__, 2).'/config');
        DevelopmentEnvironment::configure($app);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database target');
        $app->bootstrapWith([LoadEnvironmentVariables::class, LoadConfiguration::class]);
    }
}
