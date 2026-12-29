<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssistedRecovery
{
    public function begin(array $data, User $admin): void
    {
        DB::transaction(function () use ($data, $admin) {
            $this->administrator($admin->id, $admin->access_version);
            $owner = User::query()->lockForUpdate()->findOrFail($data['user_id']);
            abort_if($owner->id === $admin->id || $owner->status === AccountStatus::Invited || $owner->activation_rejected_at, 403);
            abort_unless($owner->access_version === ($data['access_version'] ?? null), 409);
            $email = Str::lower($data['replacement']);
            $this->available($email);
            $token = bin2hex(random_bytes(32));
            $expires = now()->addMinutes((int) config('auth.passwords.users.expire'));
            $owner->forceFill(['recovery_request' => Crypt::encryptString(json_encode([
                'actor' => $admin->id, 'actor_version' => $admin->access_version, 'version' => $owner->access_version,
                'email' => $email, 'expires' => $expires->timestamp, 'role' => $owner->role->value,
            ], JSON_THROW_ON_ERROR)), 'recovery_hash' => hash('sha256', $token)])->save();
            AccountAudit::lifecycle('recovery_requested', $admin->id, $owner->id, reason: $data['reason'], changes: ['assisted' => true], outcome: 'pending');
            SendAccountMail::deliver($email, 'Verify your replacement mailbox', 'Confirm this address and set a new password. If you did not request recovery, ignore this message.', SendAccountMail::linkTo('recovery.finish', ['token' => $token]), true);
        }, 3);
    }

    public function finish(string $token, string $password): void
    {
        try {
            DB::transaction(function () use ($token, $password) {
                $owner = User::query()->where('recovery_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
                $request = json_decode(Crypt::decryptString($owner->recovery_request), true, 512, JSON_THROW_ON_ERROR);
                abort_if($request['expires'] <= now()->timestamp || $owner->access_version !== $request['version']
                    || $owner->status === AccountStatus::Invited || $owner->activation_rejected_at || $request['role'] !== $owner->role->value, 404);
                abort_unless($request['actor'] ?? null, 404);
                $this->administrator($request['actor'], $request['actor_version']);
                $this->available($request['email']);
                Password::deleteToken($owner);
                DB::table('account_email_changes')->where('user_id', $owner->id)->whereNull('completed_at')
                    ->update(['old_token_hash' => null, 'new_token_hash' => null, 'expires_at' => now(), 'updated_at' => now()]);
                DB::table('membership_claims')->whereNull('completed_at')->where(fn ($q) => $q->where('requested_by', $owner->id)
                    ->orWhereIn('email', [$owner->email, $request['email']]))->update(['token_hash' => null]);
                DB::table('membership_activations')->where('user_id', $owner->id)->update(['code_hash' => null]);
                $owner->forceFill(['email' => $request['email'], 'email_verified_at' => now(), 'password' => $password,
                    'access_version' => (string) Str::uuid(), 'remember_token' => Str::random(60), 'recovery_request' => null, 'recovery_hash' => null])->save();
                Password::deleteToken($owner);
                AccountAudit::lifecycle('recovery_completed', $request['actor'], $owner->id, changes: ['status' => $owner->status->value, 'assisted' => true]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['replacement' => 'Choose another mailbox.']);
        }
    }

    private function available(string $email): void
    {
        if (User::query()->whereRaw('lower(email)=?', [$email])->exists()) {
            throw ValidationException::withMessages(['replacement' => 'Choose another mailbox.']);
        }
    }

    private function administrator(string $id, ?string $version): void
    {
        $actor = User::query()->sharedLock()->findOrFail($id);
        abort_unless($actor->role === AccountRole::Admin && $actor->is_active && $actor->access_version === $version, 403);
    }
}
