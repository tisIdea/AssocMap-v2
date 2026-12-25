<?php

namespace App\Services;

use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SystemUserAccess
{
    public function __construct(private AccountAudit $audit) {}

    public function change(User $actor, string $id, string $action, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $action, $reason) {
            $accounts = User::query()->whereKey([$actor->id, strtolower($id)])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $admin = $accounts->get($actor->id);
            abort_unless($admin, 403);
            Gate::forUser($admin)->authorize('manageAccounts', User::class);
            abort_unless($admin->access_version === $actor->access_version, 403);
            $target = $accounts->get(strtolower($id));
            abort_unless($target, 404);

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

            $target->status = $after;
            $target->admin_suspended_by = $action === 'deactivate' ? $admin->id : null;
            $target->access_version = (string) Str::uuid();
            $target->setRememberToken(Str::random(60));
            $target->save();
            $this->audit->record($after === AccountStatus::Active ? 'account_reactivated' : 'account_deactivated', $target->id, [
                'actor_id' => $admin->id, 'previous_status' => $before->value, 'new_status' => $after->value,
                'reason' => $reason, 'occurred_at' => now()->toIso8601String(),
            ]);
        }, 3);
    }
}
