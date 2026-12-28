<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Applies the same scope to the audit list and its filtered export.
final class AuditLogQuery
{
    public function filtered(array $filters): Builder
    {
        $query = DB::table('audit_logs')->select(['id', 'occurred_at', 'category', 'event', 'outcome', 'actor_id', 'actor_name', 'actor_role', 'subject_type', 'subject_id', 'subject_label']);
        if (isset($filters['anchor_at'], $filters['anchor_id'])) {
            // Bind explicit UTC to timestamptz independently of the PostgreSQL session timezone.
            $anchor = $filters['anchor_at'].(DB::getDriverName() === 'pgsql' ? '+00:00' : '');
            $query->where(fn ($query) => $query->where('occurred_at', '<', $anchor)
                ->orWhere(fn ($query) => $query->where('occurred_at', '=', $anchor)->where('id', '<=', $filters['anchor_id'])));
        }
        foreach (['category', 'outcome', 'event', 'actor_id'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        // The visible dates describe calendar days in the Philippines.
        if (isset($filters['from'])) {
            $query->where('occurred_at', '>=', Carbon::parse($filters['from'], 'Asia/Manila')->startOfDay()->utc()->format(DB::getDriverName() === 'pgsql' ? 'Y-m-d H:i:sP' : 'Y-m-d H:i:s'));
        }
        if (isset($filters['to'])) {
            $query->where('occurred_at', '<', Carbon::parse($filters['to'], 'Asia/Manila')->addDay()->startOfDay()->utc()->format(DB::getDriverName() === 'pgsql' ? 'Y-m-d H:i:sP' : 'Y-m-d H:i:s'));
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id');
    }
}
