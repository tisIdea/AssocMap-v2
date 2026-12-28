<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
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
    ];

    public function record(string $event, string $outcome, ?string $subjectType = null, ?string $subjectId = null, array $before = [], array $after = [], ?User $authenticatedActor = null): void
    {
        if (! isset(self::EVENTS[$event]) || ! in_array($outcome, ['success', 'failed', 'denied'], true)) {
            throw new InvalidArgumentException('Unsupported audit event or outcome.');
        }
        if (($subjectType === null) !== ($subjectId === null)
            || ($subjectType !== null && (! in_array($subjectType, ['user', 'field_officer_invitation'], true) || (! Str::isUuid($subjectId) && ! ctype_digit($subjectId))))) {
            throw new InvalidArgumentException('Unsupported audit subject.');
        }
        // Callers record failed or denied actions after rolling back their business transaction.
        [$category, $fields] = self::EVENTS[$event];
        $actor = $authenticatedActor ?? auth('web')->user();
        $actor = $actor instanceof User && $actor->exists ? $actor : null;

        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid7(),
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
            'channel' => request()->route() === null && app()->runningInConsole() ? 'console' : 'web',
        ]);
    }

    private function safeValues(array $values, array $fields): ?string
    {
        $safe = [];
        foreach ($fields as $field => $type) {
            if ($type === 'boolean' && isset($values[$field]) && is_bool($values[$field])) {
                $safe[$field] = $values[$field];
            }
        }

        return $safe === [] ? null : json_encode($safe, JSON_THROW_ON_ERROR);
    }
}
