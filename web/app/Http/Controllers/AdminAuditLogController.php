<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use App\Services\AuditLogQuery;
use App\Services\AuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

// Serves the private administrator audit list and individual entries.
class AdminAuditLogController extends Controller
{
    public function index(AuditLogFilterRequest $request): JsonResponse|Response
    {
        $auditQuery = app(AuditLogQuery::class);
        $filters = $auditQuery->withCutoff($request->validated());
        // Keyset navigation uses both time and ID so inserts cannot shift later pages.
        $query = $auditQuery->filtered($filters);
        $entries = (clone $query)->cursorPaginate(25);
        $entries->appends($filters);
        $view = [];
        if (! $request->expectsJson()) {
            // Count against the same cutoff without changing how the cursor advances.
            $first = $entries->first();
            $start = $first === null ? 0 : 1 + (clone $query)->reorder()->where(fn ($scope) => $scope
                ->where('occurred_at', '>', $first->occurred_at)
                ->orWhere(fn ($tie) => $tie->where('occurred_at', $first->occurred_at)->where('id', '>', $first->id)))->count();
            $total = (clone $query)->reorder()->count();
            $users = $auditQuery->actorNames($filters);
            $eventKeys = AuditRecorder::eventKeys($filters['category'] ?? null);
            $actions = array_combine($eventKeys, array_map(AuditLogQuery::actionLabel(...), $eventKeys));
            asort($actions);
            $rows = $auditQuery->displayRows($entries->getCollection());
            $view = compact('start', 'total', 'users', 'actions', 'rows');
        }
        // Record access after reading so this request cannot appear in its own results.
        app(AuditRecorder::class)->record('audit.viewed', 'success');

        if (! $request->expectsJson()) {
            return response()->view('admin.audit.index', compact('entries', 'filters') + $view)->header('Cache-Control', 'no-store, private');
        }

        return response()->json($entries)
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(AuditLogFilterRequest $request, string $id): JsonResponse|Response
    {
        $entry = DB::table('audit_logs')->where('id', $id)->first();
        abort_if($entry === null, 404);
        app(AuditRecorder::class)->record('audit.viewed', 'success', 'audit_log', $id);

        if (! $request->expectsJson()) {
            $filters = $request->validated();

            return response()->view('admin.audit.show', compact('entry', 'filters'))->header('Cache-Control', 'no-store, private');
        }

        return response()->json($entry)->header('Cache-Control', 'no-store, private');
    }
}
