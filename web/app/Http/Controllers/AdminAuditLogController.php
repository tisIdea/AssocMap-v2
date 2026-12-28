<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuditLogFilterRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminAuditLogController extends Controller
{
    public function index(AuditLogFilterRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = DB::table('audit_logs')->select(['id', 'occurred_at', 'category', 'event', 'outcome', 'actor_id', 'actor_name', 'actor_role', 'subject_type', 'subject_id', 'subject_label']);
        foreach (['category', 'outcome', 'event', 'actor_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc());
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($filters['to'], 'Asia/Manila')->addDay()->startOfDay()->utc());
        }

        return response()->json($query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(25)->appends($filters))
            ->header('Cache-Control', 'no-store, private');
    }

    public function show(AuditLogFilterRequest $request, string $id): JsonResponse
    {
        $entry = DB::table('audit_logs')->where('id', $id)->first();
        abort_if($entry === null, 404);

        return response()->json($entry)->header('Cache-Control', 'no-store, private');
    }
}
