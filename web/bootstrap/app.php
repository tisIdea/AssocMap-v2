<?php

// Bootstraps the application and its request handling.

use App\Exceptions\ServiceFailureResponse;
use App\Http\Controllers\ConnectionStatusController;
use App\Http\Middleware\DevelopmentPreview;
use App\Http\Middleware\EnsureSystemAdministrator;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // This route must work even if a database-backed session cannot start.
        then: function (): void {
            Route::get('/connection-status', ConnectionStatusController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/admin');
        $middleware->alias(['system-admin' => EnsureSystemAdministrator::class, 'development-preview' => DevelopmentPreview::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, DevelopmentPreview::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(ServiceFailureResponse::render(...));
    })->create();
