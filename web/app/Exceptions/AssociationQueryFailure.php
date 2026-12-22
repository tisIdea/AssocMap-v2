<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PDOException;

final class AssociationQueryFailure
{
    private const ROUTES = [
        'admin.associations.preview',
        'admin.associations.preview.correct',
        'admin.associations.store',
        'admin.associations.members.update',
        'admin.associations.president.update',
        'admin.associations.officers.swap',
        'admin.associations.registration-reference.*',
        'field-officer.associations.roster.*',
        'admin.projects.harvests.store',
        'admin.projects.harvests.sales.store',
        'field-officer.projects.visits.store',
        'field-officer.projects.harvests.*',
        'field-officer.projects.deliveries.*',
        'field-officer.projects.trainings.*',
        'field-officer.projects.issues.*',
        'admin.projects.close',
        'member.projects.issues.store',
        'membership-applications.*',
        'projects.activity-summary',
        'projects.issues.*',
        'projects.status.*',
        'projects.sites.*',
        'projects.production.*',
        'projects.finance.*',
        'projects.approval-reviews.*',
        'projects.approval-allocations.*',
        'admin.projects.approval.download',
        'field-officer.projects.approval.download',
        'public.project-sites',
    ];

    private const REQUEST_ID = 'assocmap.association_failure_id';

    public static function report(PDOException $exception): ?bool
    {
        $request = request();
        if (! $request->routeIs(...self::ROUTES)) {
            return null;
        }

        $state = (string) ($exception->errorInfo[0] ?? $exception->getCode());
        Log::error('Association database request failed.', [
            'request_id' => self::requestId($request),
            'route' => $request->route()->getName(),
            'sqlstate' => preg_match('/\A[A-Z0-9]{5}\z/', $state) === 1 ? $state : 'unknown',
        ]);

        return false;
    }

    public static function render(PDOException $exception, Request $request): JsonResponse|Response|null
    {
        if (! $request->routeIs(...self::ROUTES)) {
            return null;
        }

        $id = self::requestId($request);

        if ($request->routeIs('projects.approval-reviews.*', 'projects.approval-allocations.*')) {
            return response()->json(['message' => 'The approval request could not be completed.', 'request_id' => $id], 500, [
                'Cache-Control' => 'no-store, private',
                'X-Request-Id' => $id,
            ]);
        }

        if ($request->routeIs('projects.sites.*') && $request->expectsJson()) {
            return response()->json(['message' => 'The project site request could not be completed.', 'request_id' => $id], 500, [
                'Cache-Control' => 'no-store, private',
                'X-Request-Id' => $id,
            ]);
        }

        if ($request->routeIs('projects.production.*') && $request->expectsJson()) {
            return response()->json(['message' => 'The project production request could not be completed.', 'request_id' => $id], 500, [
                'Cache-Control' => 'no-store, private',
                'X-Request-Id' => $id,
            ]);
        }

        if ($request->routeIs('projects.finance.*') && $request->expectsJson()) {
            return response()->json(['message' => 'The project finance request could not be completed.', 'request_id' => $id], 500, [
                'Cache-Control' => 'no-store, private',
                'X-Request-Id' => $id,
            ]);
        }

        if ($request->routeIs('projects.issues.*', 'projects.status.*') && $request->expectsJson()) {
            return response()->json(['message' => 'The project request could not be completed.', 'request_id' => $id], 500, [
                'Cache-Control' => 'no-store, private',
                'X-Request-Id' => $id,
            ]);
        }

        return response("The association request could not be completed. Reference {$id}.", 500, [
            'Cache-Control' => 'no-store, private',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Request-Id' => $id,
        ]);
    }

    private static function requestId(Request $request): string
    {
        if (! $request->attributes->has(self::REQUEST_ID)) {
            $request->attributes->set(self::REQUEST_ID, (string) Str::uuid());
        }

        return $request->attributes->get(self::REQUEST_ID);
    }
}
