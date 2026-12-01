<?php

use App\Exceptions\AssociationQueryFailure;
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
        $middleware->alias(['system-admin' => EnsureSystemAdministrator::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(AssociationQueryFailure::report(...));
        $exceptions->render(AssociationQueryFailure::render(...));
    })->create();
