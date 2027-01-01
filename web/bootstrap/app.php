<?php

use App\Exceptions\AssociationQueryFailure;
use App\Exceptions\ServiceFailureResponse;
use App\Http\Controllers\ConnectionStatusController;
use App\Http\Middleware\DevelopmentCsrfToken;
use App\Http\Middleware\DevelopmentPreview;
use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\PreventPrivateResponseCaching;
use App\Http\Middleware\RequireAccountRole;
use App\Http\Middleware\RequireProjectSchema;
use App\Http\Middleware\UseRailwayClientIp;
use App\Http\Middleware\WorkflowAudit;
use App\Support\DevelopmentEnvironment;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::get('/connection-status', ConnectionStatusController::class);
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        if (app()->bound('development.profile')) {
            $middleware->web(replace: [ValidateCsrfToken::class => DevelopmentCsrfToken::class]);
        }
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->append(UseRailwayClientIp::class);
        $middleware->web(prepend: [PreventPrivateResponseCaching::class]);
        // TEMP: remove RequireProjectSchema after the projects migrations are applied
        $middleware->web(append: [WorkflowAudit::class, EnsureActiveAccount::class, RequireProjectSchema::class]);
        $middleware->redirectGuestsTo(fn (Request $request) => route(
            $request->is('field', 'association', 'field-officer', 'field-officer/*', 'member', 'member/*') ? 'account.login' : 'login'
        ));
        $middleware->redirectUsersTo(fn (Request $request) => $request->user('web')->role->home());
        $middleware->alias(['role' => RequireAccountRole::class, 'development-preview' => DevelopmentPreview::class]);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, EnsureActiveAccount::class);
        $middleware->prependToPriorityList(EnsureActiveAccount::class, WorkflowAudit::class);
        $middleware->prependToPriorityList(AuthenticatesRequests::class, DevelopmentPreview::class);
        // TEMP: remove after the projects migrations are applied
        $middleware->prependToPriorityList(SubstituteBindings::class, RequireProjectSchema::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->expectsJson()
            || $request->routeIs('projects.approval-reviews.*', 'projects.approval-allocations.*'));
        $exceptions->dontFlash(['code', 'tracking_number', 'activation_fishr']);
        $exceptions->render(function (TooManyRequestsHttpException $exception, Request $request) {
            if (! $request->routeIs('account.signup.store', 'account.signup.code.*', 'account.signup.fishr')) {
                return null;
            }

            $activation = $request->hasSession() ? $request->session()->get('membership_activation', []) : [];
            Log::info('Membership activation request_throttled', [
                'membership_id' => $activation['membership_id'] ?? null,
                'request_id' => $activation['request_id'] ?? (string) Str::uuid7(),
            ]);
            $headers = $exception->getHeaders();
            $seconds = max(1, (int) ($headers['Retry-After'] ?? 1));
            $headers['Retry-After'] = $seconds;
            $message = "Too many requests. Try again in {$seconds} seconds.";

            return $request->expectsJson()
                ? response()->json(['message' => $message, 'retry_after' => $seconds], 429, $headers)
                : response($message, 429, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        });
        $exceptions->report(AssociationQueryFailure::report(...));
        $exceptions->report(ServiceFailureResponse::reportAccountFailure(...));
        $exceptions->render(AssociationQueryFailure::render(...));
        $exceptions->render(ServiceFailureResponse::render(...));
    })->create();

DevelopmentEnvironment::configure($app);

return $app;
