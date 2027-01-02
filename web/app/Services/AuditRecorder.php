<?php

namespace App\Services;

use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class AuditRecorder
{
    // Each approved event declares the only values that may enter the log.
    private const EVENTS = [
        'auth.login' => ['accounts_access', []],
        'auth.logout' => ['accounts_access', []],
        'account.password_reset' => ['accounts_access', []],
        'account.password_changed' => ['accounts_access', []],
        'account.email_change_requested' => ['accounts_access', []],
        'account.email_changed' => ['accounts_access', []],
        'account.password_reset_requested' => ['accounts_access', []],
        'account.invitation_issued' => ['accounts_access', []],
        'account.invitation_reissued' => ['accounts_access', []],
        'account.invitation_revoked' => ['accounts_access', []],
        'account.invitation_accepted' => ['accounts_access', []],
        'access.admin_denied' => ['accounts_access', []],
        'account.status_changed' => ['accounts_access', ['is_active' => 'boolean']],
        'audit.viewed' => ['accounts_access', []],
        'audit.exported' => ['accounts_access', []],
        'membership.document_accessed' => ['associations', []],
        'association.established' => ['associations', []],
        'association.description_changed' => ['associations', []],
        'association.officer_appointed' => ['associations', ['position' => ['president', 'vice_president', 'secretary', 'treasurer']]],
        'membership.contact_updated' => ['associations', []],
        'membership.intake_changed' => ['associations', ['open' => 'boolean']],
        'membership.application_submitted' => ['associations', []],
        'membership.application_verified' => ['associations', ['status' => ['submitted', 'verified']]],
        'membership.application_decided' => ['associations', ['status' => ['submitted', 'verified', 'approved', 'declined']]],
        'membership.claim_requested' => ['associations', []],
        'membership.claim_approved' => ['associations', []],
        'membership.claim_completed' => ['associations', []],
        'project.registered' => ['projects', []],
        'project.approval_accessed' => ['projects', []],
        'project.photo_uploaded' => ['projects', []],
        'project.photo_visibility_changed' => ['projects', ['published' => 'boolean']],
        'project.site_created' => ['projects', ['published' => 'boolean']],
        'project.site_updated' => ['projects', ['published' => 'boolean']],
        'project.site_archived' => ['projects', ['published' => 'boolean']],
        'project.closed' => ['projects', ['status' => ['Not Started', 'Ongoing', 'Suspended', 'Completed', 'Cancelled']]],
        'operation.meeting_scheduled' => ['operations', ['qualifies_for_membership' => 'boolean']],
        'operation.meeting_attendance_recorded' => ['operations', ['late' => 'boolean', 'substituted' => 'boolean']],
        'operation.meeting_decided' => ['operations', ['status' => ['scheduled', 'finalized', 'cancelled']]],
        'operation.qr_attendance_opened' => ['operations', []],
        'operation.qr_attendance_scan' => ['operations', []],
        'operation.qr_attendance_issued' => ['operations', []],
        'operation.qr_attendance_confirmed' => ['operations', []],
        'operation.qr_attendance_closed' => ['operations', []],
        'operation.delivery_saved' => ['operations', ['status' => ['scheduled', 'completed', 'cancelled'], 'quantity' => 'decimal']],
        'operation.training_saved' => ['operations', ['status' => ['scheduled', 'completed', 'cancelled']]],
        'operation.training_attendance_recorded' => ['operations', []],
        'operation.cycle_started' => ['operations', []],
        'operation.harvest_window_changed' => ['operations', ['harvest_start_days' => 'decimal', 'harvest_end_days' => 'decimal']],
        'operation.production_target_changed' => ['operations', ['target_kg' => 'decimal']],
        'operation.harvest_saved' => ['operations', ['quantity' => 'decimal']],
        'operation.sale_saved' => ['operations', ['quantity_sold' => 'decimal', 'unit_price' => 'decimal']],
        'operation.harvest_use_saved' => ['operations', ['quantity_used' => 'decimal']],
        'operation.visit_recorded' => ['operations', []],
        'operation.issue_reported' => ['operations', []],
        'operation.issue_logged' => ['operations', []],
        'operation.issue_reviewed' => ['operations', ['status' => ['pending', 'logged', 'duplicate', 'dismissed']]],
        'operation.issue_investigated' => ['operations', ['resolved' => 'boolean']],
        'operation.issue_resolved' => ['operations', ['resolved' => 'boolean']],
    ];

    // The action filter uses the same event vocabulary as the recorder.
    public static function eventKeys(?string $category = null): array
    {
        return array_keys($category === null || $category === '' ? self::EVENTS : array_filter(
            self::EVENTS,
            static fn (array $event): bool => $event[0] === $category,
        ));
    }

    public function record(string $event, string $outcome, ?string $subjectType = null, ?string $subjectId = null, array $before = [], array $after = [], ?User $authenticatedActor = null): void
    {
        if (! isset(self::EVENTS[$event]) || ! in_array($outcome, ['success', 'failed', 'denied'], true)) {
            throw new InvalidArgumentException('Unsupported audit event or outcome.');
        }
        if (($subjectType === null) !== ($subjectId === null)
            || ($subjectType !== null && (! in_array($subjectType, ['user', 'field_officer_invitation', 'association', 'membership', 'membership_application', 'membership_claim', 'officer_term', 'project', 'project_site', 'project_photo', 'association_meeting', 'project_delivery', 'project_training', 'production_cycle', 'commodity', 'project_harvest', 'project_harvest_sale', 'project_harvest_use', 'project_visit', 'project_issue', 'project_issue_report', 'audit_log'], true) || (! Str::isUuid($subjectId) && ! ctype_digit($subjectId))))) {
            throw new InvalidArgumentException('Unsupported audit subject.');
        }
        // Callers record failed or denied actions after rolling back their business transaction.
        [$category, $fields] = self::EVENTS[$event];
        $actor = $authenticatedActor ?? auth('web')->user();
        $actor = $actor instanceof User && $actor->exists ? $actor : null;

        $record = [
            'id' => (string) Str::uuid7(),
            // SQLite's CURRENT_TIMESTAMP has only second precision; use UTC microseconds for new events.
            // PostgreSQL interprets offset-free input in its session timezone.
            'occurred_at' => now('UTC')->format(DB::getDriverName() === 'pgsql' ? 'Y-m-d H:i:s.uP' : 'Y-m-d H:i:s.u'),
            'category' => $category,
            'event' => $event,
            'outcome' => $outcome,
            'actor_id' => $actor?->getAuthIdentifier(),
            'actor_name' => $actor ? Str::limit(trim($actor->first_name.' '.$actor->last_name), 150, '') : null,
            'actor_role' => $actor ? ($actor->staff_role ?? 'association_member') : null,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'old_values' => $this->safeValues($before, $fields),
            'new_values' => $this->safeValues($after, $fields),
        ];
        if (Schema::hasColumn('audit_logs', 'channel')) {
            $record['channel'] = request()->route() === null && app()->runningInConsole() ? 'console' : 'web';
        }
        DB::table('audit_logs')->insert($record);
    }

    private function safeValues(array $values, array $fields): ?string
    {
        $safe = [];
        foreach ($fields as $field => $type) {
            if ($type === 'boolean' && isset($values[$field]) && is_bool($values[$field])) {
                $safe[$field] = $values[$field];
            }
            if (is_array($type) && isset($values[$field]) && in_array($values[$field], $type, true)) {
                $safe[$field] = $values[$field];
            }
            // Store financial and quantity values as fixed-precision strings, never binary floats.
            if ($type === 'decimal' && array_key_exists($field, $values)) {
                $value = $values[$field];
                if ($value === null) {
                    $safe[$field] = null;
                } elseif (is_scalar($value) && ! is_bool($value) && preg_match('/\A\d{1,14}(?:\.\d{1,2})?\z/', (string) $value)) {
                    $safe[$field] = (string) BigDecimal::of((string) $value)->toScale(2);
                }
            }
        }

        return $safe === [] ? null : json_encode($safe, JSON_THROW_ON_ERROR);
    }
}
