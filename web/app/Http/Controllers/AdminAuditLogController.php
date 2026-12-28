<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use App\Services\AuditLogQuery;
use App\Services\AuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Serves the private administrator audit list and individual entries.
class AdminAuditLogController extends Controller
{
    public function index(AuditLogFilterRequest $request): JsonResponse|Response
    {
        $filters = $request->validated();
        // A server-issued upper time bound exists even when the current filter returns no rows.
        if (! isset($filters['anchor_at'])) {
            $filters['anchor_at'] = Carbon::now('UTC')->format('Y-m-d H:i:s.u');
            $filters['anchor_id'] = 'ffffffff-ffff-ffff-ffff-ffffffffffff';
        }
        // Keyset navigation uses both time and ID so inserts cannot shift later pages.
        $entries = app(AuditLogQuery::class)->filtered($filters)->cursorPaginate(25);
        $entries->appends($filters);
        // Record access after reading so this request cannot appear in its own results.
        app(AuditRecorder::class)->record('audit.viewed', 'success');

        if (! $request->expectsJson()) {
            return response()->view('admin.audit.index', compact('entries', 'filters'))->header('Cache-Control', 'no-store, private');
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
