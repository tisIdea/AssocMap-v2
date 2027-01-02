<?php

// Registers application-wide services and startup settings.

namespace App\Providers;

use App\Models\User;
use App\Services\AssociationAccountAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        Gate::define('act-as-association-officer', fn (User $user, int|string $associationId, string $position) => app(AssociationAccountAccess::class)->canActAs($user, $associationId, $position));
    }
}
