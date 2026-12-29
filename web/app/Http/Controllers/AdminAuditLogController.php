<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use App\Services\AuditLogQuery;
use App\Services\AuditRecorder;
use Illuminate\Support\Str;

final class AdminAuditLogController
{
    public function index(AuditLogFilterRequest $request, AuditLogQuery $query, AuditRecorder $audit)
    {
        $filters = $request->validated();
        $filters['anchor_at'] ??= now('UTC')->format('Y-m-d H:i:s.u');
        $entries = $query->filtered($filters)->cursorPaginate(25)->appends($filters);
        if (empty($filters['cursor'])) {
            $audit->record('audit.viewed', actor: $request->user());
        }
        if ($request->expectsJson()) {
            return response()->json($entries);
        }
        $events = $query->history()->distinct()->orderBy('action')->get(['event', 'action']);

        return view('admin.audit.index', compact('entries', 'filters', 'events'));
    }

    public function show(AuditLogFilterRequest $request, AuditLogQuery $query, AuditRecorder $audit, string $id)
    {
        $entry = $query->detail($id);
        $uuid = Str::isUuid($id) ? $id : Str::after($id, '-');
        $audit->record('audit.viewed', 'success', 'audit_log', Str::isUuid($uuid) ? $uuid : null, actor: $request->user());
        $filters = $request->validated();

        return $request->expectsJson() ? response()->json($entry) : view('admin.audit.show', compact('entry', 'filters'));
    }
}
