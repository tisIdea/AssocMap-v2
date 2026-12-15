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
        if (! $connectionFailure) {
            // A healthy database check cannot prove that an unrelated error is fixed.
            $html = str_replace('data-failure-type="connection"', 'data-failure-type="server"', $html);
            $html = str_replace('AssocMap can’t connect right now. Please check your internet connection and try again.', 'Something went wrong while opening AssocMap. Please try again later.', $html);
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
