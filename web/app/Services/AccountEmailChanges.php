<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountEmailChanges
{
    public function request(User $actor, string $email, string $password): void
    {
        DB::transaction(function () use ($actor, $email, $password): void {
            $owner = AccountPasswords::lockAndVerify($actor, $password);
            $this->requireAvailable($email);
            $oldToken = bin2hex(random_bytes(32));
            $newToken = bin2hex(random_bytes(32));
            DB::table('account_email_changes')->upsert([[
                'user_id' => $owner->id, 'old_email' => $owner->email, 'new_email' => $email,
                'old_token_hash' => hash('sha256', $oldToken), 'new_token_hash' => hash('sha256', $newToken),
                'old_confirmed_at' => null, 'new_confirmed_at' => null, 'completed_at' => null,
                'expires_at' => now()->addDay(), 'created_at' => now(), 'updated_at' => now(),
            ]], ['user_id'], [
                'old_email', 'new_email', 'old_token_hash', 'new_token_hash', 'old_confirmed_at',
                'new_confirmed_at', 'completed_at', 'expires_at', 'updated_at',
            ]);

            // Record the request without storing either email address or confirmation token.
            app(AuditRecorder::class)->record('account.email_change_requested', 'success', 'user', (string) $owner->id);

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

    public function confirm(string $side, string $token): bool
    {
        try {
            return DB::transaction(function () use ($side, $token): bool {
                $candidate = $this->valid($side, $token)->firstOrFail();
                $user = User::query()->lockForUpdate()->findOrFail($candidate->user_id);
                $change = $this->valid($side, $token)->lockForUpdate()->firstOrFail();
                abort_unless($user->is_active && $user->email === $change->old_email, 404);
                $changes = [$side.'_confirmed_at' => now(), $side.'_token_hash' => null, 'updated_at' => now()];
                $other = $side === 'old' ? 'new_confirmed_at' : 'old_confirmed_at';
                $complete = $change->{$other} !== null;
                if ($complete) {
                    $this->requireAvailable($change->new_email);
                    Password::deleteToken($user);
                    $user->forceFill(['email' => $change->new_email, 'email_verified_at' => now(), 'remember_token' => Str::random(60)])->save();
                    $changes['completed_at'] = now();
                }
                DB::table('account_email_changes')->where('id', $change->id)->update($changes);
                if ($complete) {
                    app(AuditRecorder::class)->record('account.email_changed', 'success', 'user', (string) $user->id);
                }

                return $complete;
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
