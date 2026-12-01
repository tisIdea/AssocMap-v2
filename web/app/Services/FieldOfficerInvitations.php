<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FieldOfficerInvitations
{
    public function invite(User $actor, string $email): void
    {
        DB::transaction(function () use ($actor, $email): void {
            $this->lockAdministrator($actor);
            DB::table('field_officer_invitations')->where('email', $email)->lockForUpdate()->first();
            $this->rejectExistingAccount($email);
            $this->issue(['email' => $email, 'invited_by' => $actor->id]);
        }, 3);
    }

    public function resend(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lockAdministrator($actor);
            $invitation = $this->pending()->where('id', $id)->lockForUpdate()->firstOrFail();
            $this->rejectExistingAccount($invitation->email);
            $this->issue(['email' => $invitation->email, 'invited_by' => $actor->id]);
        }, 3);
    }

    public function revoke(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lockAdministrator($actor);
            $updated = $this->pending()->where('id', $id)->update([
                'revoked_at' => now(), 'token_hash' => null, 'updated_at' => now(),
            ]);
            abort_unless($updated === 1, 404);
        }, 3);
    }

    public function pending(): Builder
    {
        return DB::table('field_officer_invitations')->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public function valid(string $token): Builder
    {
        return $this->pending()->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now());
    }

    /** @param array{token: string, account: array{first_name: string, last_name: string, password: string}} $acceptance */
    public function accept(array $acceptance): void
    {
        try {
            DB::transaction(function () use ($acceptance): void {
                $invitation = $this->valid($acceptance['token'])->lockForUpdate()->firstOrFail();
                $this->rejectExistingAccount($invitation->email);

                $user = new User;
                $user->fill(['email' => $invitation->email] + $acceptance['account']);
                $user->forceFill(['staff_role' => 'field_officer', 'is_active' => true, 'email_verified_at' => now()])->save();
                DB::table('field_officer_invitations')->where('id', $invitation->id)->update([
                    'accepted_at' => now(), 'token_hash' => null, 'updated_at' => now(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }

    /** @param array{email: string, invited_by: int} $invitation */
    private function issue(array $invitation): void
    {
        $token = bin2hex(random_bytes(32));
        DB::table('field_officer_invitations')->upsert([$invitation + [
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addHours(48), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['email'], ['token_hash', 'invited_by', 'expires_at', 'revoked_at', 'updated_at']);

        SendAccountMail::deliver($invitation['email'], 'AssocMap Field Officer invitation', 'Accept your invitation and set a password using this link within 48 hours.',
            SendAccountMail::linkTo('account.invitation.show', ['token' => $token]));
    }

    private function lockAdministrator(User $actor): void
    {
        $admin = User::query()->sharedLock()->find($actor->id);
        abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
    }

    private function rejectExistingAccount(string $email): void
    {
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }
}
