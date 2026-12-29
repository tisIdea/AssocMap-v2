<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password as Broker;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AccountPasswords
{
    public function __construct(private AccountAudit $audit) {}

    public static function rules(): array
    {
        return ['bail', 'required', 'string', 'confirmed', Password::min(12), 'regex:/\A[^\x00]{12,72}\z/'];
    }

    public function requestReset(string $email): void
    {
        DB::transaction(function () use ($email): void {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
            app(AuditRecorder::class)->record('account.password_reset_requested');
            $this->audit->record('password_reset_requested', $user?->id);
            Broker::sendResetLink($this->recoveryCredentials($user, $email), function (User $owner, string $token): void {
                SendAccountMail::deliver($owner->email, 'Reset your AssocMap password',
                    'Use this link to reset your password. It expires in '.config('auth.passwords.users.expire').' minutes. If you did not request this, ignore this message.',
                    SendAccountMail::linkTo('account.password.reset', ['token' => $token, 'email' => $owner->email]));
            });
        }, 3);
    }

    public function reset(array $credentials): bool
    {
        return DB::transaction(function () use ($credentials): bool {
            $user = User::query()->whereRaw('LOWER(email) = ?', [$credentials['email']])->lockForUpdate()->first();
            $credentials = $this->recoveryCredentials($user, $credentials['email']) + $credentials;
            $status = Broker::reset($credentials, function (User $owner, string $password): void {
                $this->savePassword($owner, $password);
                AccountAudit::lifecycle('password_reset', $owner->id, $owner->id);
                DB::afterCommit(fn () => event(new PasswordReset($owner)));
            });

            return $status === Broker::PASSWORD_RESET;
        }, 3);
    }

    private function recoveryCredentials(?User $user, string $email): array
    {
        $eligible = $user?->status === AccountStatus::Active && $user->email_verified_at !== null
            && ! $user->membershipAccessIsRevoked();

        // A null primary key never matches, keeping rejected requests inside the broker's timebox.
        return ['email' => $user?->email ?? $email, 'id' => $eligible ? $user->id : null];
    }

    public function change(User $actor, string $currentPassword, string $password): string
    {
        return DB::transaction(function () use ($actor, $currentPassword, $password): string {
            $owner = self::lockAndVerify($actor, $currentPassword);
            $this->savePassword($owner, $password);
            AccountAudit::lifecycle('password_changed', $owner->id, $owner->id);
            Broker::deleteToken($owner);

            return $owner->access_version;
        }, 3);
    }

    public static function lockAndVerify(User $actor, string $password): User
    {
        $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_unless($owner->is_active && ! $owner->membershipAccessIsRevoked()
            && $owner->access_version === $actor->access_version, 403);
        if (! Hash::check($password, $owner->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        return $owner;
    }

    private function savePassword(User $owner, string $password): void
    {
        $owner->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'access_version' => (string) Str::uuid()])->save();
        DB::table('account_email_changes')->where('user_id', $owner->id)->whereNull('completed_at')->update([
            'old_token_hash' => null, 'new_token_hash' => null, 'expires_at' => now(), 'updated_at' => now(),
        ]);
        SendAccountMail::deliver($owner->email, 'Your AssocMap password changed',
            'Your password was changed. If you did not make this change, reset your password and contact your AssocMap administrator.');
    }
}
