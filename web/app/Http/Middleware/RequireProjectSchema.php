<?php

namespace App\Http\Middleware;

use App\Support\ProjectSchema;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireProjectSchema
{
    public function handle(Request $request, Closure $next): Response
    {
        if (($request->routeIs('member.meetings', 'member.meetings.*', 'member.meeting-record') && ! ProjectSchema::meetingsAvailable())
            || ($request->routeIs('membership-applications.attendance') && ! ProjectSchema::membershipAttendanceAvailable())
            || ($request->routeIs(
                'admin.projects.*', 'admin.commodities.*', 'field-officer.projects.*', 'field-officer.project-status.*', 'member.projects.*',
                'member.training-attendance*', 'member.project-activity', 'projects.*', 'project-map.*', 'gis.*',
                'public.project-sites', 'public.map.association', 'public.map.photo',
                '*.workspace.projects', '*.workspace.monitoring', '*.workspace.visits', '*.workspace.issues',
                '*.workspace.trainings', '*.workspace.program-activities', '*.workspace.schedules', '*.workspace.timeline',
            ) && ! ProjectSchema::available())) {
            $message = 'This feature is not available yet.';
            $headers = ['Cache-Control' => 'no-store, private'];

            return $request->expectsJson()
                ? response()->json(['message' => $message], 503, $headers)
                : response($message, 503, $headers + ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $next($request);
    }
}
