<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

final class AuditRecorder
{
    // Each approved event declares the only values that may enter the log.
    private const EVENTS = [
        'auth.login' => ['accounts_access', []],
        'auth.logout' => ['accounts_access', []],
        'account.status_changed' => ['accounts_access', ['is_active' => 'boolean']],
        'audit.viewed' => ['accounts_access', []],
    ];

    public function record(string $event, string $outcome, ?string $subjectType = null, ?string $subjectId = null, array $before = [], array $after = []): void
    {
        if (! isset(self::EVENTS[$event]) || ! in_array($outcome, ['success', 'failed', 'denied'], true)) {
            throw new InvalidArgumentException('Unsupported audit event or outcome.');
        }
        if (($subjectType === null) !== ($subjectId === null)
            || ($subjectType !== null && ($subjectType !== 'user' || (! Str::isUuid($subjectId) && ! ctype_digit($subjectId))))) {
            throw new InvalidArgumentException('Unsupported audit subject.');
        }
        if ($outcome !== 'success' && DB::transactionLevel() > 0) {
            throw new LogicException('Record failed or denied events after the business transaction rolls back.');
        }

        [$category, $fields] = self::EVENTS[$event];
        $actor = auth('web')->user();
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
            'channel' => app()->runningInConsole() ? 'console' : 'web',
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
