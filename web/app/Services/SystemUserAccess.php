<?php

namespace App\Services;

use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\FieldAssignment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SystemUserAccess
{
    private const REASSIGN_FIRST = 'Reassign all current and future association coverage before deactivating this Field Officer.';

    public function __construct(private AccountAudit $audit) {}

    public function change(User $actor, string $id, string $action, string $reason, ?string $expectedVersion): void
    {
        DB::transaction(function () use ($actor, $id, $action, $reason, $expectedVersion) {
            $accounts = $this->lockAccounts($actor, strtolower($id));
            $admin = $accounts->get($actor->id);
            $target = $accounts->get(strtolower($id));
            abort_unless($target, 404);
            if ($target->access_version !== $expectedVersion) {
                throw ValidationException::withMessages(['access_version' => 'This account changed. Refresh the directory and review its current status.']);
            }

            // A distinct, locked active administrator always remains after suspension.
            if ($admin->is($target)) {
                throw ValidationException::withMessages(['action' => 'You cannot deactivate your own account.']);
            }
            [$before, $after] = match ($action) {
                'deactivate' => [AccountStatus::Active, AccountStatus::Suspended],
                'reactivate' => [AccountStatus::Suspended, AccountStatus::Active],
            };
            if (! $target->supportsAccountManagement() || $target->status !== $before
                || ($action === 'reactivate' && ! $target->canBeReactivated())) {
                throw ValidationException::withMessages(['action' => 'This action is unavailable for the current account status. Review the account and try again.']);
            }

            $suspendingOfficer = $after === AccountStatus::Suspended && $target->role === AccountRole::FieldOfficer;
            if ($suspendingOfficer && FieldAssignment::query()->where('field_officer_id', $target->id)
                ->endingAfter($this->coverageDate())->exists()) {
                throw ValidationException::withMessages(['action' => self::REASSIGN_FIRST]);
            }

            $target->status = $after;
            $target->admin_suspended_by = $action === 'deactivate' ? $admin->id : null;
            $target->access_version = (string) Str::uuid();
            $target->setRememberToken(Str::random(60));
            try {
                $target->save();
            } catch (QueryException $error) {
                // Let the transaction roll back on the database's final coverage check.
                if ($suspendingOfficer && ($error->errorInfo[0] ?? null) === '23514'
                    && str_contains($error->errorInfo[2] ?? '', 'Transfer current and future assignments before deactivation or role change')) {
                    throw ValidationException::withMessages(['action' => self::REASSIGN_FIRST]);
                }

                throw $error;
            }
            AccountAudit::lifecycle($after === AccountStatus::Active ? 'account_reactivated' : 'account_deactivated', $admin->id, $target->id, reason: $reason,
                changes: ['from' => $before->value, 'to' => $after->value]);
            $this->audit->record($after === AccountStatus::Active ? 'account_reactivated' : 'account_deactivated', $target->id, [
                'actor_id' => $admin->id, 'previous_status' => $before->value, 'new_status' => $after->value,
                'reason' => $reason, 'occurred_at' => now()->toIso8601String(),
            ]);
        }, 3);
    }

    public function reassign(User $actor, string $outgoingId, array $data): void
    {
        DB::transaction(function () use ($actor, $outgoingId, $data) {
            $outgoingId = strtolower($outgoingId);
            $incomingId = strtolower($data['field_officer_id']);
            $accounts = $this->lockAccounts($actor, $outgoingId, $incomingId);
            $incoming = $accounts->get($incomingId);
            if ($incomingId === $outgoingId || $incoming?->role !== AccountRole::FieldOfficer || ! $incoming->is_active) {
                throw ValidationException::withMessages(['field_officer_id' => 'Select a different active Field Officer.']);
            }

            $today = $this->coverageDate();
            $coverage = FieldAssignment::query()->whereKey($data['assignment_id'])
                ->where('field_officer_id', $outgoingId)->endingAfter($today);
            $association = Association::query()->whereIn('id', (clone $coverage)->select('association_id'))
                ->whereNull('archived_at')->lockForUpdate()->first();
            $assignment = $association ? $coverage->where('association_id', $association->id)->lockForUpdate()->first() : null;
            if (! $assignment || $accounts->get($outgoingId)?->role !== AccountRole::FieldOfficer) {
                throw ValidationException::withMessages(['assignment_id' => 'This assignment changed or ended. Refresh the directory and try again.']);
            }
            if (! $assignment->supportsTransferHistory()) {
                throw ValidationException::withMessages(['assignment_id' => 'The database update is required before coverage can be reassigned.']);
            }
            if ($assignment->transferVersion() !== strtolower($data['assignment_version'])) {
                throw ValidationException::withMessages(['assignment_id' => 'This assignment changed or ended. Refresh the directory and try again.']);
            }

            $before = $assignment->getAttributes();
            $version = $assignment->transferVersion();
            $transferId = (string) Str::uuid7();
            $replacement = $this->transferPeriod($assignment, $incoming, $today, $transferId);
            DB::table('field_officer_transfers')->insert([
                'id' => $transferId,
                'association_id' => $association->id,
                'outgoing_officer_id' => $outgoingId,
                'incoming_officer_id' => $incomingId,
                'admin_id' => $actor->id,
                'previous_assignment_id' => $assignment->id,
                'replacement_assignment_id' => $replacement->id,
                'previous_version' => $version,
                'reason' => $data['reason'],
                'previous_starts_on' => $before['starts_on'],
                'effective_on' => $replacement->starts_on->toDateString(),
                'scheduled_ends_on' => $before['ends_on'],
                'outgoing_capacity_slot' => $before['capacity_slot'],
                'incoming_capacity_slot' => $replacement->capacity_slot,
            ]);
            $this->audit->record('field_officer_reassigned', $outgoingId, [
                'actor_id' => $actor->id, 'association_id' => $association->id, 'reason' => $data['reason'],
                'previous_assignment' => $before, 'new_assignment' => $replacement->getAttributes(),
                'outgoing_ends_on' => $replacement->starts_on->toDateString(), 'occurred_at' => now()->toIso8601String(),
            ]);
        }, 3);
    }

    private function transferPeriod(FieldAssignment $assignment, User $incoming, string $today, string $transferId): FieldAssignment
    {
        $start = $assignment->starts_on->toDateString();
        $slot = FieldAssignment::availableSlot($incoming, max($start, $today), $assignment->ends_on?->toDateString())
            ?? throw ValidationException::withMessages(['field_officer_id' => 'This officer has no slot available for the full assignment period.']);

        // Only elapsed coverage can form a non-empty historical period.
        if ($start < $today) {
            $replacement = $assignment->replicate();
            $assignment->ends_on = $today;
            $assignment->save();
            $replacement->starts_on = $today;
        } else {
            $replacement = $assignment;
        }
        $replacement->field_officer_id = $incoming->id;
        $replacement->capacity_slot = $slot;
        $replacement->transfer_version = $transferId;
        $replacement->save();

        return $replacement;
    }

    private function lockAccounts(User $actor, string ...$ids): Collection
    {
        $accounts = User::query()->whereKey([$actor->id, ...$ids])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $admin = $accounts->get($actor->id);
        abort_unless($admin && $admin->access_version === $actor->access_version, 403);
        Gate::forUser($admin)->authorize('manageAccounts', User::class);

        return $accounts;
    }

    private function coverageDate(): string
    {
        // Use the same transaction date as PostgreSQL's check_officer_departure.
        return DB::scalar("select (now() AT TIME ZONE 'Asia/Manila')::date");
    }
}
