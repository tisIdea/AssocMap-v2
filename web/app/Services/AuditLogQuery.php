<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Applies the same scope to the audit list and its filtered export.
final class AuditLogQuery
{
    public const NAMED_SUBJECTS = ['user' => 'users', 'project' => 'projects', 'association' => 'associations'];

    public const CATEGORIES = ['' => 'All Activity', 'accounts_access' => 'Accounts and Access', 'associations' => 'Associations', 'projects' => 'Projects', 'operations' => 'Operations'];

    public const OUTCOMES = ['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied'];

    // A direct visit to either export receives the same server-issued cutoff as the list.
    public function withCutoff(array $filters): array
    {
        return $filters + [
            'anchor_at' => Carbon::now('UTC')->format('Y-m-d H:i:s.u'),
            'anchor_id' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
        ];
    }

    public function actorNames(array $filters): array
    {
        return $this->filtered(array_intersect_key($filters, array_flip(['anchor_at', 'anchor_id'])))
            ->reorder()->select('actor_id')->selectRaw('MIN(actor_name) AS display_name')
            ->whereNotNull('actor_id')->whereNotNull('actor_name')->groupBy('actor_id')
            ->orderBy('display_name')->pluck('display_name', 'actor_id')->all();
    }

    // This is the public-facing report shape for administrators. Technical fields stay out.
    public function displayRows(Collection $entries): Collection
    {
        $roles = ['system_admin' => 'System Administrator', 'field_officer' => 'Field Officer', 'association_member' => 'Association Member'];
        $names = [];
        foreach (self::NAMED_SUBJECTS as $type => $table) {
            $ids = $entries->where('subject_type', $type)->whereNotNull('subject_id')->pluck('subject_id')->unique();
            if ($ids->isEmpty() || ! Schema::hasTable($table)) {
                continue;
            }
            // Keep binding counts compatible with SQLite when exporting many distinct records.
            foreach ($ids->chunk(500) as $batch) {
                $records = DB::table($table)->whereIn(DB::raw('CAST(id AS TEXT)'), $batch);
                $resolved = match ($type) {
                    'user' => $records->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($user) => [$user->id => trim($user->first_name.' '.$user->last_name)])->all(),
                    'project' => $records->pluck('project_name', 'id')->all(),
                    default => $records->pluck('name', 'id')->all(),
                };
                $names[$type] = ($names[$type] ?? []) + $resolved;
            }
        }

        return $entries->mapWithKeys(function ($entry) use ($names, $roles): array {
            $record = $entry->subject_label ?: ($names[$entry->subject_type][$entry->subject_id] ?? null);
            if (! $entry->subject_label && $entry->subject_type === 'user' && (string) $entry->subject_id === (string) $entry->actor_id && $entry->actor_name) {
                $record = $entry->actor_name;
            }
            $record = $record ?: (str_starts_with($entry->event, 'audit.') ? 'Audit Log' : 'Not recorded');
            $time = Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila');

            return [$entry->id => [
                'time' => $time->format('d M Y, H:i:s'),
                'datetime' => $time->toIso8601String(),
                'user' => $entry->actor_name ?: 'Not recorded',
                'role' => $entry->actor_role ? ($roles[$entry->actor_role] ?? Str::headline($entry->actor_role)) : 'Not recorded',
                'action' => self::actionLabel($entry->event, $entry->outcome),
                'record' => $record,
                'outcome' => self::OUTCOMES[$entry->outcome] ?? 'Not recorded',
            ]];
        });
    }

    public static function actionLabel(string $event, ?string $outcome = null): string
    {
        return match ($event) {
            'auth.login' => $outcome === 'failed' ? 'Sign-in attempt' : 'Signed in',
            'auth.logout' => 'Signed out',
            'audit.viewed' => 'Viewed audit log',
            'audit.exported' => 'Exported audit log',
            'access.admin_denied' => 'Administrator access denied',
            'membership.document_accessed' => 'Viewed membership document',
            'project.approval_accessed' => 'Viewed project approval',
            default => Str::headline(Str::after($event, 'operation.') === $event
                ? str_replace('.', ' ', $event)
                : Str::after($event, 'operation.')),
        };
    }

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
        if (isset($filters['search'])) {
            // Treat percent and underscore as literal characters, and match readable action labels.
            $search = $filters['search'];
            $pattern = '%'.strtr(Str::lower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $matchesLabel = fn ($label) => Str::contains(Str::lower($label), Str::lower($search));
            $actions = array_filter(AuditRecorder::eventKeys(), fn ($event) => $event !== 'auth.login' && $matchesLabel(self::actionLabel($event)));
            $query->where(function ($scope) use ($pattern, $actions, $matchesLabel): void {
                $scope->whereRaw("LOWER(actor_name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(subject_label) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereIn('event', $actions);
                foreach (['success', 'failed'] as $outcome) {
                    if ($matchesLabel(self::actionLabel('auth.login', $outcome))) {
                        $scope->orWhere(fn ($login) => $login->where('event', 'auth.login')->where('outcome', $outcome));
                    }
                }
                // Use the same allowlisted live names shown when no snapshot label was captured.
                foreach (self::NAMED_SUBJECTS as $type => $table) {
                    if (! Schema::hasTable($table)) {
                        continue;
                    }
                    $name = match ($type) {
                        'user' => "first_name || ' ' || last_name",
                        'project' => 'project_name',
                        default => 'name',
                    };
                    $scope->orWhere(fn ($record) => $record->where('subject_type', $type)->whereNull('subject_label')
                        ->whereExists(fn ($lookup) => $lookup->selectRaw('1')->from($table)
                            ->whereRaw("CAST({$table}.id AS TEXT) = audit_logs.subject_id")
                            ->whereRaw("LOWER({$name}) LIKE ? ESCAPE '!'", [$pattern])));
                }
            });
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
