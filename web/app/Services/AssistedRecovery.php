<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AssistedRecovery
{
    public function sendSms(string $email): array
    {
        $owner = User::query()->whereRaw('lower(email)=?', [Str::lower($email)])->first();
        $code = (string) random_int(10000000, 99999999);
        $key = 'alternative-contact:'.hash('sha256', Str::lower($email));
        $eligible = $owner?->role === AccountRole::AssociationMember && $owner->verified_recovery_phone
            && ! $owner->activation_rejected_at && ! RateLimiter::tooManyAttempts($key, 3);
        RateLimiter::hit($key, 600);
        $sent = $eligible && app(TextBeeSms::class)->send(Crypt::decryptString($owner->verified_recovery_phone), "AssocMap recovery code: $code. It expires in 10 minutes. Never share this code.");

        return ['id' => $sent ? $owner->id : null, 'version' => $owner?->access_version, 'hash' => Hash::make($code), 'expires' => now()->addMinutes(10)->timestamp, 'attempts' => 0];
    }

    public function begin(array $data, ?User $admin = null, ?array $proof = null): void
    {
        DB::transaction(function () use ($data, $admin, $proof) {
            if ($admin) {
                $this->administrator($admin->id, $admin->access_version);
            } elseif (! $proof || $proof['expires'] <= now()->timestamp || $proof['attempts'] >= 5 || ! $proof['id'] || ! Hash::check($data['code'], $proof['hash'])) {
                throw ValidationException::withMessages(['code' => 'Invalid or expired proof. Request a new code.']);
            }
            $owner = User::query()->lockForUpdate()->findOrFail($admin ? $data['user_id'] : $proof['id']);
            abort_if($owner->id === $admin?->id || $owner->status === AccountStatus::Invited || $owner->activation_rejected_at, 403);
            if ($admin) {
                abort_unless($owner->access_version === ($data['access_version'] ?? null), 409);
            } else {
                abort_unless($owner->role === AccountRole::AssociationMember && $owner->verified_recovery_phone && $owner->access_version === $proof['version'], 403);
            }
            $email = Str::lower($data['replacement']);
            $this->available($email);
            $token = bin2hex(random_bytes(32));
            $expires = now()->addMinutes((int) config('auth.passwords.users.expire'));
            $owner->forceFill(['recovery_request' => Crypt::encryptString(json_encode([
                'actor' => $admin?->id, 'actor_version' => $admin?->access_version, 'version' => $owner->access_version,
                'email' => $email, 'expires' => $expires->timestamp, 'role' => $owner->role->value,
            ], JSON_THROW_ON_ERROR)), 'recovery_hash' => hash('sha256', $token)])->save();
            AccountAudit::lifecycle('recovery_requested', $admin?->id ?? $owner->id, $owner->id, reason: $data['reason'] ?? 'Verified alternative contact', changes: ['assisted' => (bool) $admin], outcome: 'pending');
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
                if ($request['actor']) {
                    $this->administrator($request['actor'], $request['actor_version']);
                }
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
                AccountAudit::lifecycle('recovery_completed', $request['actor'] ?? $owner->id, $owner->id, changes: ['status' => $owner->status->value, 'assisted' => (bool) $request['actor']]);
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
