<?php

use App\Exceptions\AssociationQueryFailure;
use App\Exceptions\WorkflowAuditFailure;
use App\Exceptions\ServiceFailureResponse;
use App\Http\Controllers\ConnectionStatusController;
use App\Http\Middleware\DevelopmentPreview;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\EnsureSystemAdministrator;
use App\Http\Middleware\PreventPrivateResponseCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void { Route::get('/connection-status', ConnectionStatusController::class); },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [PreventPrivateResponseCaching::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => route(
            $request->is('field-officer', 'field-officer/*', 'member', 'member/*') ? 'account.login' : 'login'
        ));
        $middleware->redirectUsersTo(fn (Request $request) => route(match ($request->user('web')?->staff_role) {
            'system_admin' => 'admin',
            'field_officer' => 'field-officer.index',
            default => 'member.index',
        }));
        $middleware->alias(['system-admin' => EnsureSystemAdministrator::class, 'development-preview' => DevelopmentPreview::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, DevelopmentPreview::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['tracking_number', 'token', 'receipt']);
        // Record bounded workflow failures before the existing response renderers handle them.
        $exceptions->render(WorkflowAuditFailure::render(...));
        $exceptions->report(WorkflowAuditFailure::report(...));
        $exceptions->report(AssociationQueryFailure::report(...));
        $exceptions->render(AssociationQueryFailure::render(...));
        $exceptions->render(ServiceFailureResponse::render(...));
    })->create();
