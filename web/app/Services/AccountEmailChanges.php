<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountEmailChanges
{
    public function sendVerification(User $actor): void
    {
        DB::transaction(function () use ($actor): void {
            $owner = $this->unverifiedOwner($actor);
            $link = URL::temporarySignedRoute('account.mailbox.show', now()->addHour(), [
                'proof' => $this->mailboxProof($owner),
            ], absolute: false);
            SendAccountMail::deliver($owner->email, 'Verify your AssocMap recovery email',
                'Sign in to your account and confirm this mailbox within one hour to enable password recovery. If you did not request this, ignore this message.',
                rtrim(config('app.url'), '/').$link);
        }, 3);
    }

    public function verifyMailbox(User $actor, string $proof): void
    {
        DB::transaction(function () use ($actor, $proof): void {
            $owner = $this->unverifiedOwner($actor);
            abort_unless(hash_equals($this->mailboxProof($owner), $proof), 403);
            Password::deleteToken($owner);
            $owner->forceFill(['email_verified_at' => now()])->save();
            AccountAudit::lifecycle('recovery_email_verified', $owner->id, $owner->id);
            app(AccountAudit::class)->record('recovery_email_verified', $owner->id);
        }, 3);
    }

    private function unverifiedOwner(User $actor): User
    {
        $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless($owner->is_active && ! $owner->membershipAccessIsRevoked()
            && $owner->access_version === $actor->access_version && $owner->email_verified_at === null, 403);

        return $owner;
    }

    public function mailboxProof(User $user): string
    {
        return hash_hmac('sha256', $user->id.'|'.$user->access_version.'|'.$user->email, config('app.key'));
    }

    public function request(User $actor, string $email, string $password): void
    {
        DB::transaction(function () use ($actor, $email, $password): void {
            $owner = AccountPasswords::lockAndVerify($actor, $password);
            $this->requireAvailable($email);
            $oldToken = bin2hex(random_bytes(32));
            $newToken = bin2hex(random_bytes(32));
            AccountAudit::lifecycle('email_change_requested', $owner->id, $owner->id, outcome: 'pending');
            DB::table('account_email_changes')->upsert([[
                'id' => (string) Str::uuid7(),
                'user_id' => $owner->id, 'old_email' => $owner->email, 'new_email' => $email,
                'old_token_hash' => hash('sha256', $oldToken), 'new_token_hash' => hash('sha256', $newToken),
                'old_confirmed_at' => null, 'new_confirmed_at' => null, 'completed_at' => null,
                'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
            ]], ['user_id'], [
                'old_email', 'new_email', 'old_token_hash', 'new_token_hash', 'old_confirmed_at',
                'new_confirmed_at', 'completed_at', 'expires_at', 'updated_at',
            ]);

            SendAccountMail::deliver($owner->email, 'Confirm the change from your current AssocMap email',
                'An email change was requested. If this was you, confirm within 24 hours. If you did not request this, ignore the link and change your password.',
                SendAccountMail::linkTo('account.email.confirm', ['side' => 'old', 'token' => $oldToken]));
            SendAccountMail::deliver($email, 'Confirm your new AssocMap email', 'Confirm this mailbox for your AssocMap account within 24 hours.',
                SendAccountMail::linkTo('account.email.confirm', ['side' => 'new', 'token' => $newToken]));
        }, 3);
    }

    public function valid(string $side, string $token): Builder
    {
        abort_unless(in_array($side, ['old', 'new'], true), 404);

        return DB::table('account_email_changes')->whereNull('completed_at')->where('expires_at', '>', now())
            ->where($side.'_token_hash', hash('sha256', $token));
    }

    public function confirm(string $side, string $token): ?User
    {
        try {
            return DB::transaction(function () use ($side, $token): ?User {
                $candidate = $this->valid($side, $token)->firstOrFail();
                $user = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
                $change = $this->valid($side, $token)->lockForUpdate()->firstOrFail();
                abort_unless($user->is_active && ! $user->membershipAccessIsRevoked() && $user->email === $change->old_email, 404);
                $changes = [$side.'_confirmed_at' => now(), $side.'_token_hash' => null, 'updated_at' => now()];
                $other = $side === 'old' ? 'new_confirmed_at' : 'old_confirmed_at';
                $complete = $change->{$other} !== null;
                if ($complete) {
                    $this->requireAvailable($change->new_email);
                    Password::deleteToken($user);
                    $user->forceFill([
                        'email' => $change->new_email, 'email_verified_at' => now(),
                        'remember_token' => Str::random(60), 'access_version' => (string) Str::uuid(),
                    ])->save();
                    Password::deleteToken($user);
                    AccountAudit::lifecycle('email_changed', $user->id, $user->id);
                    $changes['completed_at'] = now();
                }
                DB::table('account_email_changes')->where('id', $change->id)->update($changes);

                return $complete ? $user : null;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'The requested email address is already in use.']);
        }
    }

    private function requireAvailable(string $email): void
    {
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'The requested email address is already in use.']);
        }
    }
}
