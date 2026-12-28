<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use App\Services\AuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Serves the private administrator audit list and individual entries.
class AdminAuditLogController extends Controller
{
    public function index(AuditLogFilterRequest $request): JsonResponse|Response
    {
        $filters = $request->validated();
        $query = DB::table('audit_logs')->select(['id', 'occurred_at', 'category', 'event', 'outcome', 'actor_id', 'actor_name', 'actor_role', 'subject_type', 'subject_id', 'subject_label']);
        // Limit newer UUIDv7 entries during navigation; concurrent commits may still shift pages.
        $filters['before_id'] ??= (string) Str::uuid7();
        $query->where('id', '<', $filters['before_id']);
        foreach (['category', 'outcome', 'event', 'actor_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['from'])) {
            // Date filters follow Philippine calendar days while stored timestamps use UTC.
            $query->where('occurred_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc());
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($filters['to'], 'Asia/Manila')->addDay()->startOfDay()->utc());
        }

        $entries = $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25)->appends($filters);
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
