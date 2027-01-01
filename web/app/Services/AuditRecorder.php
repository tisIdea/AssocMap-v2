<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class AuditRecorder
{
    // Existing immutable histories are read directly. Only missing events belong here.
    private const EVENTS = [
        'accounts_access' => ['auth.login', 'auth.logout', 'access.admin_denied', 'account.password_reset_requested', 'account.role_changed', 'audit.viewed', 'audit.exported'],
        'associations' => ['association.established', 'association.roster_imported', 'association.officer_appointed', 'association.description_changed',
            'association.cover_uploaded', 'association.cover_replaced', 'association.cover_removed',
            'association.reference_updated', 'association.reference_accessed', 'membership.contact_updated', 'membership.intake_changed', 'membership.claim_requested', 'membership.claim_approved', 'membership.document_accessed'],
        'projects' => ['project.registered', 'project.approval_accessed', 'project.evidence_accessed'],
        'operations' => ['meeting.scheduled', 'meeting.attendance_recorded', 'meeting.decided', 'report.generated', 'report.exported', 'workflow.rejected'],
    ];

    public function record(string $event, string $outcome = 'success', ?string $subjectType = null, ?string $subjectId = null, array $before = [], array $after = [], ?User $actor = null): void
    {
        $category = array_find_key(self::EVENTS, fn ($events) => in_array($event, $events, true));
        if (! $category || ! in_array($outcome, ['success', 'failed', 'denied'], true)
            || ($subjectId !== null && (! Str::isUuid($subjectId) || ! in_array($subjectType, ['user', 'association', 'membership', 'claim', 'meeting', 'application', 'project', 'audit_log'], true)))) {
            throw new InvalidArgumentException('Invalid audit entry.');
        }

        if ($actor && ! $actor->exists) {
            throw new InvalidArgumentException('Actor must be a persisted account.');
        }
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid7(),
            'occurred_at' => now('UTC')->format('Y-m-d H:i:s.uP'),
            'category' => $category, 'event' => $event, 'outcome' => $outcome,
            'actor_id' => $actor?->id, 'actor_role' => $actor?->recognizedRole()?->value,
            'actor_name' => $actor ? Str::limit(trim($actor->first_name.' '.$actor->last_name), 150, '') : null,
            'subject_type' => $subjectId ? $subjectType : null, 'subject_id' => $subjectId,
            'old_values' => self::values($before), 'new_values' => self::values($after),
        ]);
    }

    private static function values(array $input): ?string
    {
        $safe = self::safeValues($input);

        return $safe ? json_encode($safe, JSON_THROW_ON_ERROR) : null;
    }

    public static function safeValues(array $input): array
    {
        $safe = [];
        foreach (['open', 'qualifies_for_membership', 'substituted'] as $key) {
            if (is_bool($input[$key] ?? null)) {
                $safe[$key] = $input[$key];
            }
        }
        foreach (['added', 'removed', 'rows_created', 'rows_skipped'] as $key) {
            if (is_int($input[$key] ?? null)) {
                $safe[$key] = $input[$key];
            }
        }
        foreach (['position' => AssociationPosition::OFFICER_CODES, 'status' => ['scheduled', 'finalized', 'cancelled'], 'role' => ['admin', 'field_officer', 'association_member'],
            'format' => ['pdf', 'xlsx'], 'report' => array_keys(config('reports.types', [])), 'reason' => ['Access denied', 'Request rejected', 'Validation failed', 'Rate limited', 'Sign-in unsuccessful']] as $key => $allowed) {
            if (in_array($input[$key] ?? null, $allowed, true)) {
                $safe[$key] = $input[$key];
            }
        }
        if (isset($input['route']) && is_string($input['route']) && app('router')->has($input['route'])) {
            $safe['route'] = $input['route'];
        }
        if (is_string($input['field_officer_id'] ?? null) && Str::isUuid($input['field_officer_id'])) {
            $safe['field_officer_id'] = $input['field_officer_id'];
        }

        return $safe;
    }
}
