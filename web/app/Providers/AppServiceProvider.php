<?php

// Registers application-wide services and startup settings.

namespace App\Providers;

use App\Models\User;
use App\Services\AssociationAccountAccess;
use Aws\CommandInterface;
use Aws\Middleware;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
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
}
