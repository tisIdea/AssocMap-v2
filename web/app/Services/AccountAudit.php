<?php

namespace App\Services;

use App\Models\AssociationPosition;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AccountAudit
{
    public static function maskEmail(?string $email): ?string
    {
        return $email === null ? null : mb_substr($email, 0, 1).'***@***';
    }

    public function authentication(Login|Failed|Logout|PasswordReset $event): void
    {
        $action = match ($event::class) {
            Login::class => 'login',
            Failed::class => 'login_failed',
            Logout::class => 'logout',
            PasswordReset::class => 'password_reset',
        };

        if ($event instanceof Login && $event->guard === 'web') {
            try {
                app(AuditRecorder::class)->record('auth.login', actor: $event->user);
            } catch (\Throwable) {
                // SessionGuard writes the identity before dispatching Login.
                auth('web')->forgetUser();
                session()->invalidate();
                session()->regenerateToken();
                Log::critical('Sign-in refused because access history could not be recorded.');
                abort(503, 'Sign-in is temporarily unavailable.');
            }
        }

        $this->record($action, $event->user?->getAuthIdentifier());
    }

    public function roleChanged(User $user): void
    {
        if ($user->wasChanged('role')) {
            app(AuditRecorder::class)->record('account.role_changed', 'success', 'user', $user->id,
                ['role' => $user->getRawOriginal('role')], ['role' => $user->role->value], auth('web')->user());
            $this->record('role_changed', $user->id, [
                'previous_role' => $user->getRawOriginal('role'), 'role' => $user->role->value,
            ]);
        }
    }

    public function positionChanged(Membership $member, User $actor, AssociationPosition $previous, AssociationPosition $position, ?string $reason = null): void
    {
        $context = [
            'association_id' => $member->association_id, 'membership_id' => $member->id, 'actor_id' => $actor->id,
            'previous_position' => $previous->value, 'position' => $position->value,
        ];
        DB::table('association_position_audits')->insert($context + ['reason' => $reason, 'user_id' => $member->user_id, 'created_at' => now()]);
        $this->record('position_changed', $member->user_id, $context);
    }

    public static function lifecycle(string $action, ?string $actor, ?string $user = null, ?string $application = null, ?string $member = null, ?string $reason = null, array $changes = [], string $outcome = 'completed'): void
    {
        DB::table('account_lifecycle_events')->insert([
            'id' => (string) Str::uuid7(), 'actor_id' => $actor, 'user_id' => $user,
            'application_id' => $application, 'membership_id' => $member, 'action' => $action, 'outcome' => $outcome,
            'reason' => $reason, 'changes' => json_encode($changes, JSON_THROW_ON_ERROR),
        ]);
    }

    public function record(string $action, ?string $userId = null, array $context = []): void
    {
        $write = fn () => rescue(fn () => Log::info('Account access '.$action, ['user_id' => $userId] + $context), report: false);

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($write);
        } else {
            $write();
        }
    }
}
