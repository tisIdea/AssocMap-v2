<?php

// Registers application-wide services and startup settings.

namespace App\Providers;

use App\Http\Requests\WorkspaceLoginRequest;
use App\Models\User;
use App\Services\AccountAudit;
use App\Services\AssociationAccountAccess;
use App\Support\RosterIdentity;
use App\Support\TestDatabaseTarget;
use Aws\CommandInterface;
use Aws\Middleware;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if (! in_array($event->command, ['migrate:fresh', 'migrate:refresh', 'migrate:reset', 'db:wipe'], true)) {
                return;
            }
            if (! $this->app->environment('testing')) {
                throw new InvalidArgumentException('Database resets require the testing environment.');
            }
            $connection = $event->input->getParameterOption('--database', config('database.default'));
            TestDatabaseTarget::assertDisposable(config("database.connections.{$connection}") ?? []);
        });

        $limiterStore = config('cache.limiter') ?? config('cache.default');
        if (! $this->app->environment('testing')
            && (config("cache.stores.{$limiterStore}.driver") === 'array'
                || config('cache.stores.'.config('cache.default').'.driver') === 'array')) {
            throw new InvalidArgumentException('Account activation requires a persistent cache store.');
        }

        $audit = app(AccountAudit::class);
        Event::listen(Login::class, static function (Login $event): void {
            if ($event->guard === 'web') {
                session()->put('account_access_version', $event->user->access_version);
            }
        });
        Event::listen([Login::class, Failed::class, Logout::class, PasswordReset::class], $audit->authentication(...));
        User::updated($audit->roleChanged(...));

        RateLimiter::for('workspace-login', fn (Request $request) => Limit::perMinute(5)
            ->by(hash('sha256', WorkspaceLoginRequest::normalizedEmail($request).'|'.$request->ip()))
            ->response(function (Request $request, array $headers) use ($audit) {
                $audit->record('login_failed', context: ['reason' => 'throttled']);

                return $request->expectsJson()
                    ? response()->json(['message' => WorkspaceLoginRequest::FAILURE], 429, $headers)
                    : response(WorkspaceLoginRequest::FAILURE, 429, $headers);
            }));

        RateLimiter::for('member-activation', fn (Request $request) => $this->activationLimits(
            $request, $request->only('association_id', 'first_name', 'last_name'),
            ipLimit: 120, targetLimit: 10,
        ));
        RateLimiter::for('member-otp-send', fn (Request $request) => $this->otpLimits($request, 60, 10));
        RateLimiter::for('member-otp-verify', fn (Request $request) => $this->otpLimits($request, 240, 30));

        Gate::define('act-as-association-officer', fn (User $user, string $associationId, string $position) => app(AssociationAccountAccess::class)->canActAs($user, $associationId, $position));

        Storage::extend('r2', static function (Application $app, #[\SensitiveParameter] array $config): AwsS3V3Adapter {
            foreach (['key', 'secret', 'bucket', 'endpoint'] as $field) {
                if (! is_string($config[$field] ?? null) || trim($config[$field]) === '') {
                    throw new InvalidArgumentException("Missing R2 disk configuration for {$field}.");
                }
            }
            if (parse_url($config['endpoint'], PHP_URL_SCHEME) !== 'https') {
                throw new InvalidArgumentException('The R2 endpoint must use HTTPS.');
            }

            $disk = $app->make('filesystem')->createS3Driver($config);
            $disk->getClient()->getHandlerList()->appendInit(Middleware::mapCommand(
                static function (CommandInterface $command): CommandInterface {
                    // R2 uses bucket access settings and does not implement upload ACLs.
                    if (in_array($command->getName(), ['PutObject', 'CreateMultipartUpload'], true)) {
                        unset($command['ACL']);
                    }

                    return $command;
                }
            ), 'remove_r2_upload_acl');

            return $disk;
        });
    }

    private function otpLimits(Request $request, int $ipLimit, int $targetLimit): array
    {
        $activation = $request->session()->get('membership_activation', []);

        $limits = $this->activationLimits($request, $activation['match'] ?? [], $ipLimit, $targetLimit, $activation['membership_id'] ?? null);
        $email = $activation['email'] ?? $request->input('email');
        if (is_string($email) && strlen($email) <= 255) {
            $limits[] = Limit::perHour($targetLimit)->by('email:'.hash('sha256', Str::lower(trim($email))));
        }

        return $limits;
    }

    private function activationLimits(Request $request, array $details, int $ipLimit, int $targetLimit, ?string $membershipId = null): array
    {
        $limits = [Limit::perHour($ipLimit)->by('ip:'.$request->ip())];
        $normalize = static fn ($value): string => is_string($value) ? Str::lower(Str::squish(Str::substr($value, 0, 255))) : '';
        $association = $normalize($details['association_id'] ?? null);
        $first = $normalize($details['first_name'] ?? null);
        $last = $normalize($details['last_name'] ?? null);
        if (Str::isUuid($association) && $first !== '' && $last !== '') {
            $target = hash('sha256', $association.':'.RosterIdentity::key(['first_name' => $first, 'last_name' => $last]));
            $limits[] = Limit::perHour($targetLimit)->by('name:'.$target);
        }
        if ($membershipId !== null) {
            $limits[] = Limit::perHour($targetLimit)->by('member:'.$membershipId);
        }

        return $limits;
    }
}
