<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PDOException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

// Render unexpected server failures without requiring sessions or exposing details.
class ServiceFailureResponse
{
    public static function render(Throwable $exception, Request $request): ?Response
    {
        // Preserve Laravel's normal authentication, validation, and client errors.
        if (self::handledByLaravel($exception)) {
            return null;
        }

        $connectionFailure = self::isConnectionFailure($exception);
        $status = $connectionFailure ? 503 : ($exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500);
        if ($status < 500 || $status > 599) {
            return null;
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Something went wrong. Please try again later.'], $status)
                ->header('Cache-Control', 'no-store');
        }

        $html = file_get_contents(public_path('offline.html'));
        // The fallback may be rendered at a nested URL, so its assets need the app's base path.
        $base = htmlspecialchars(rtrim($request->getBaseUrl(), '/').'/', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = str_replace('<head>', '<head><base href="'.$base.'">', $html);
        if (! $connectionFailure) {
            // A healthy database check cannot prove that an unrelated error is fixed.
            $html = str_replace('data-failure-type="connection"', 'data-failure-type="server"', $html);
            $html = str_replace('AssocMap can’t connect right now. Please check your internet connection and try again.', 'Something went wrong while opening AssocMap. Please try again later.', $html);
        }

        if (self::showDeveloperDetails($request)) {
            // The diagnostic can contain private values; only direct local debug requests may see it.
            $escape = fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $panel = '<details class="offline-developer-details"><summary>Developer error details</summary>'
                .'<div class="offline-debug-panel"><div class="offline-debug-actions">'
                .'<button type="button" id="offline-copy-error" hidden>Copy error details</button>'
                .'<span id="offline-copy-status" role="status"></span></div>'
                .'<div id="offline-error-text"><p class="offline-debug-label">Exception</p>'
                .'<h2>'.$escape($exception::class).'</h2><p class="offline-debug-message">'.$escape($exception->getMessage()).'</p>'
                .'<p class="offline-debug-location">'.$escape($exception->getFile()).':'.$exception->getLine().'</p>'
                .'<h3>Stack trace</h3><pre>'.$escape($exception->getTraceAsString()).'</pre></div></div></details>';
            $html = str_replace('</main>', $panel.'</main>', $html);
        }

        return response($html, $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    private static function handledByLaravel(Throwable $exception): bool
    {
        return match (true) {
            $exception instanceof AuthenticationException,
            $exception instanceof ValidationException,
            $exception instanceof HttpResponseException => true,
            default => false,
        };
    }

    private static function showDeveloperDetails(Request $request): bool
    {
        return config('app.env') === 'local'
            && config('app.debug') === true
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true)
            && ! $request->headers->has('X-Forwarded-For')
            && ! $request->headers->has('X-Forwarded-Host')
            && ! $request->headers->has('X-Real-IP')
            && ! $request->headers->has('Forwarded');
    }

    private static function isConnectionFailure(Throwable $exception): bool
    {
        // Only PostgreSQL connection-class SQLSTATEs are treated as outages.
        for ($current = $exception; $current; $current = $current->getPrevious()) {
            if (! $current instanceof PDOException && ! $current instanceof QueryException) {
                continue;
            }

            $state = (string) ($current->errorInfo[0] ?? $current->getCode());
            if (str_starts_with($state, '08') || preg_match('/SQLSTATE\[08[A-Z0-9]{3}\]/', $current->getMessage())) {
                return true;
            }
        }

        return false;
    }
}
