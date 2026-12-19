<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\Membership;
use App\Models\MembershipClaim;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class MembershipClaims
{
    private const MEMBER_SEND_LIMIT = 5;

    private const IP_SEND_LIMIT = 20;

    private const CODE_ATTEMPT_LIMIT = 5;

    public function matchActivation(array $details): array
    {
        $members = $this->activationMatches($details)->limit(2)->get();
        $member = $members->first();
        if ($members->count() !== 1) {
            Log::info('Membership activation identity_failed', [
                'association_id' => $details['association_id'], 'request_id' => (string) Str::uuid7(),
            ]);
            throw $this->activationUnavailable();
        }
        if ($member->user_id !== null) {
            throw ValidationException::withMessages(['activation' => 'Membership already activated or awaiting approval. Sign in, reset your password, or contact your association.']);
        }

        return [
            'identity_version' => 1,
            'match' => $details,
            'membership_id' => $member->id,
            'roster_email' => $this->rosterEmail($member),
            'request_id' => (string) Str::uuid7(),
            'started_at' => now()->timestamp,
        ];
    }

    public function sendActivationCode(array $activation, string $ip): void
    {
        $memberKey = 'membership-activation:member:'.$activation['membership_id'];
        $ipKey = 'membership-activation:ip:'.hash('sha256', $ip);
        $recipient = $this->activationRecipient($activation);

        try {
            Cache::lock($ipKey.':lock', 30)->block(3, function () use ($activation, $memberKey, $ipKey, $recipient): void {
                DB::transaction(function () use ($activation, $memberKey, $ipKey, $recipient): void {
                    $member = $this->lockActivationMember($activation);
                    $challenge = DB::table('membership_activations')->where('membership_id', $member->id)->first();
                    $firstRosterCode = $challenge && $challenge->request_id === $activation['request_id']
                        && $challenge->stage === 'new' && $activation['stage'] === 'roster'
                        && (int) $challenge->attempts === self::CODE_ATTEMPT_LIMIT;
                    if ($activation['stage'] === 'roster' && ! $firstRosterCode
                        && (! $challenge || $challenge->request_id !== $activation['request_id'] || $challenge->stage !== 'roster')) {
                        throw $this->activationUnavailable();
                    }
                    $retryAfter = $challenge && ! $firstRosterCode && $challenge->delivery_failed_at === null
                        ? Carbon::parse($challenge->sent_at)->addMinute()->timestamp - now()->timestamp : 0;
                    foreach ([$memberKey => self::MEMBER_SEND_LIMIT, $ipKey => self::IP_SEND_LIMIT] as $key => $limit) {
                        if (RateLimiter::tooManyAttempts($key, $limit)) {
                            $retryAfter = max($retryAfter, RateLimiter::availableIn($key));
                        }
                    }
                    if ($retryAfter > 0) {
                        throw new TooManyRequestsHttpException($retryAfter);
                    }

                    do {
                        $code = sprintf('%06d', random_int(0, 999999));
                    } while ($challenge && $this->activationCodeHash($challenge->request_id, $code) === $challenge->code_hash);

                    RateLimiter::hit($memberKey, 3600);
                    RateLimiter::hit($ipKey, 3600);
                    DB::table('membership_activations')->updateOrInsert(['membership_id' => $member->id], [
                        'request_id' => $activation['request_id'], 'stage' => $activation['stage'],
                        'code_hash' => $this->activationCodeHash($activation['request_id'], $code), 'attempts' => 0,
                        'sent_at' => now(), 'expires_at' => now()->addMinutes(10), 'delivery_failed_at' => null,
                    ]);
                    DB::afterCommit(fn () => $this->auditActivation('code_requested', $activation, $recipient));
                    SendAccountMail::deliver($recipient, 'Your AssocMap verification code',
                        "Your verification code is {$code}. It expires in 10 minutes. If you did not request it, ignore this message.",
                        sensitive: true, activation: [
                            'membership_id' => $member->id,
                            'request_id' => $activation['request_id'],
                            'code_hash' => $this->activationCodeHash($activation['request_id'], $code),
                        ]);
                });
            });
        } catch (LockTimeoutException|TooManyRequestsHttpException $exception) {
            $this->auditActivation('throttled', $activation, $recipient);
            throw $exception instanceof LockTimeoutException ? new TooManyRequestsHttpException(3) : $exception;
        }
        if (self::deliveryFailed($activation)) {
            throw ValidationException::withMessages(['activation' => 'Could not send the code. Try again.']);
        }
    }

    public function verifyActivationCode(array $activation, mixed $code): string
    {
        $recipient = $this->activationRecipient($activation);
        if (self::deliveryFailed($activation)) {
            throw ValidationException::withMessages(['activation' => 'Could not send the code. Try again.']);
        }

        try {
            $outcome = DB::transaction(function () use ($activation, $code): ?string {
                $member = $this->lockActivationMember($activation);
                $challenge = DB::table('membership_activations')->where('membership_id', $member->id);
                $current = (clone $challenge)->where('request_id', $activation['request_id'])->where('stage', $activation['stage'])
                    ->whereNotNull('code_hash')->whereNull('delivery_failed_at')->first();
                if (! $current) {
                    return null;
                }
                if (Carbon::parse($current->expires_at)->lte(now())) {
                    return 'expired';
                }
                if ($current->attempts >= self::CODE_ATTEMPT_LIMIT) {
                    return null;
                }

                if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code)
                    || ! hash_equals($current->code_hash, $this->activationCodeHash($activation['request_id'], $code))) {
                    $challenge->increment('attempts');

                    return null;
                }

                if ($activation['stage'] === 'new' && $activation['roster_email'] !== null
                    && $activation['roster_email'] !== $activation['email']) {
                    $challenge->update(['attempts' => self::CODE_ATTEMPT_LIMIT]);

                    return 'roster';
                }

                $pending = $activation['stage'] === 'roster';
                $this->lockRegistryMatches($member, null);
                if (User::query()->whereRaw('LOWER(email) = ?', [$activation['email']])->exists()) {
                    $challenge->update(['attempts' => self::CODE_ATTEMPT_LIMIT]);

                    return null;
                }
                $owner = $this->createAccount($activation['email'], $member, $activation['password_hash'], ! $pending);
                $member->forceFill(['user_id' => $owner->id] + ($pending ? [] : ['contact_email' => $activation['email']]))->save();
                $challenge->update([
                    'code_hash' => null, 'user_id' => $owner->id, 'pending_approval' => $pending,
                    'roster_email_before_approval' => $pending ? $activation['roster_email'] : null,
                    'roster_identity_at_verification' => $pending ? $this->rosterIdentitySnapshot($member) : null,
                ]);
                if ($activation['roster_email'] === null) {
                    DB::afterCommit(fn () => $this->auditActivation('roster_email_set', $activation, $activation['email']));
                }

                return $pending ? 'pending' : 'activated';
            }, 3);
        } catch (UniqueConstraintViolationException|ValidationException) {
            $outcome = null;
        }

        if ($outcome === 'expired') {
            $this->auditActivation('otp_expired', $activation, $recipient);
            $outcome = null;
        }
        $this->auditActivation($outcome ? 'verification_succeeded' : 'verification_failed', $activation, $recipient);
        if (! $outcome) {
            throw ValidationException::withMessages(['activation' => 'The code or sign-up could not be verified. Request another code or contact your association.']);
        }
        if ($outcome !== 'roster') {
            $this->auditActivation($outcome === 'pending' ? 'activated_pending_approval' : 'activated', $activation, $recipient);
        }

        return $outcome;
    }

    private function lockActivationMember(array $activation): Membership
    {
        $details = $activation['match'];
        Association::query()->whereNull('archived_at')->sharedLock()->find($details['association_id'])
            ?? throw $this->activationUnavailable();
        $members = $this->activationMatches($details)->orderBy('id')->lockForUpdate()->limit(2)->get();
        $member = $members->first();
        if ($members->count() !== 1 || $member->id !== $activation['membership_id'] || $member->user_id !== null
            || \App\Support\RosterIdentity::key($member->getAttributes()) !== $member->identity_key
            || $this->rosterEmail($member) !== $activation['roster_email']
            || DB::table('membership_activations')->where('membership_id', $member->id)->whereNotNull('user_id')->exists()) {
            throw $this->activationUnavailable();
        }

        return $member;
    }

    private function activationMatches(array $details): Builder
    {
        return Membership::query()->where('association_id', $details['association_id'])
            ->where('identity_key', \App\Support\RosterIdentity::key($details))
            ->where('birth_date', $details['birth_date'])->currentOn(now('Asia/Manila')->toDateString())
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'));
    }

    private function rosterIdentitySnapshot(Membership $member): string
    {
        return hash('sha256', \App\Support\RosterIdentity::key($member->getAttributes()).'|'.$member->birth_date?->toDateString());
    }

    private function rosterEmail(Membership $member): ?string
    {
        $email = Str::lower(trim($member->contact_email ?? ''));

        return $email === '' ? null : $email;
    }

    private function activationUnavailable(): ValidationException
    {
        return ValidationException::withMessages(['activation' => 'Sign-up is unavailable for these details. Contact your association.']);
    }

    private function activationRecipient(array $activation): string
    {
        return $activation['stage'] === 'roster' ? $activation['roster_email'] : $activation['email'];
    }

    private function activationCodeHash(string $requestId, string $code): string
    {
        return hash_hmac('sha256', $requestId.':'.$code, config('app.key'));
    }

    public static function deliveryFailed(array $activation): bool
    {
        return DB::table('membership_activations')->where('membership_id', $activation['membership_id'])
            ->where('request_id', $activation['request_id'])->where('stage', $activation['stage'])
            ->whereNotNull('delivery_failed_at')->exists();
    }

    private function auditActivation(string $event, array $activation, string $email): void
    {
        rescue(fn () => Log::info('Membership activation '.$event, [
            'membership_id' => $activation['membership_id'],
            'stage' => $activation['stage'] ?? null,
            'request_id' => $activation['request_id'] ?? null,
            'email' => AccountAudit::maskEmail($email),
        ]), report: false);
    }

    public function pendingActivations(): QueryBuilder
    {
        return DB::table('membership_activations')
            ->join('memberships', 'memberships.id', '=', 'membership_activations.membership_id')
            ->join('users', function ($join): void {
                $join->on('users.id', '=', 'membership_activations.user_id')->on('users.id', '=', 'memberships.user_id');
            })
            ->join('associations', 'associations.id', '=', 'memberships.association_id')
            ->whereIn('memberships.id', Membership::query()->currentOn(now('Asia/Manila')->toDateString())->select('memberships.id'))
            ->whereNull('associations.archived_at')->where('pending_approval', true);
    }

    public function reviewActivation(User $actor, string $membershipId, bool $approve): void
    {
        DB::transaction(function () use ($actor, $membershipId, $approve): void {
            $admin = User::query()->sharedLock()->find($actor->id);
            abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
            $associationId = Membership::query()->findOrFail($membershipId)->association_id;
            Association::query()->whereNull('archived_at')->sharedLock()->findOrFail($associationId);
            $member = Membership::query()->currentOn(now('Asia/Manila')->toDateString())
                ->where('association_id', $associationId)
                ->lockForUpdate()->findOrFail($membershipId);
            $pending = DB::table('membership_activations')->where('membership_id', $member->id)
                ->where('user_id', $member->user_id)->where('pending_approval', true);
            $activation = $pending->first() ?? abort(404);
            $owner = User::query()->lockForUpdate()->findOrFail($member->user_id);
            abort_unless($owner->email_verified_at && $owner->status === AccountStatus::Invited
                && $owner->role === AccountRole::AssociationMember, 409);
            $old = $activation->roster_email_before_approval;
            $new = $owner->email;
            $context = [
                'membership_id' => $member->id, 'request_id' => $activation->request_id, 'actor_id' => $admin->id,
                'old_email' => AccountAudit::maskEmail($old), 'new_email' => AccountAudit::maskEmail($new),
            ];

            if ($approve) {
                abort_unless(($old ?? $new) === $this->rosterEmail($member)
                    && ($activation->roster_identity_at_verification === null
                        || $activation->roster_identity_at_verification === $this->rosterIdentitySnapshot($member)), 409);
                $member->forceFill(['contact_email' => $new])->save();
                $owner->forceFill(['status' => AccountStatus::Active])->save();
                $pending->update([
                    'pending_approval' => false, 'approved_by' => $admin->id,
                    'roster_email_before_approval' => null, 'roster_identity_at_verification' => null,
                ]);
            } else {
                $member->forceFill(['user_id' => null])->save();
                $owner->forceFill([
                    'status' => AccountStatus::Suspended, 'activation_rejected_at' => now(),
                    'email' => $owner->id.'@rejected.invalid', 'email_verified_at' => null,
                ])->save();
                $pending->delete();
            }

            app(AccountAudit::class)->record($approve ? 'roster_email_changed' : 'activation_rejected', $owner->id, $context);
        }, 3);
    }

    /** @param array{association_id: string, first_name: string, middle_name?: ?string, last_name: string, email: string} $details */
    public function submit(?User $actor, array $details): void
    {
        $email = Str::lower(trim($details['email']));
        if ($actor !== null && ! $this->ownsActiveMailbox($actor, $email)) {
            return;
        }

        $associationId = $details['association_id'];
        $name = [
            'first_name' => Str::squish($details['first_name']),
            'middle_name' => Str::squish($details['middle_name'] ?? '') ?: null,
            'last_name' => Str::squish($details['last_name']),
        ];
        DB::transaction(function () use ($associationId, $name, $email, $actor): void {
            $association = Association::query()->whereNull('archived_at')->lockForUpdate()->find($associationId);
            if (! $association) {
                return;
            }

            // Never automatically link ambiguous names, claimed memberships, or a different mailbox.
            $members = $this->matchingMembers($associationId, $name)->lockForUpdate()->limit(2)->get();
            $member = $members->first();
            if ($members->count() !== 1 || $member->user_id !== null || ! $member->contact_email
                || Str::lower(trim($member->contact_email)) !== $email) {
                return;
            }

            DB::table('membership_claims')->insertOrIgnore($name + [
                'id' => (string) Str::uuid7(),
                'association_id' => $associationId, 'email' => $email,
                'requested_by' => $actor?->id, 'review_reason' => 'Automatic roster match',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $claim = DB::table('membership_claims')->where('association_id', $associationId)
                ->where('email', $email)->lockForUpdate()->first();
            if (! $claim || $claim->completed_at || ($claim->requested_by && $claim->requested_by !== $actor?->id)) {
                return;
            }

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $claim->id)->update($name + [
                'membership_id' => $member->id, 'requested_by' => $actor?->id,
                'approved_by' => null, 'review_reason' => 'Automatic roster match',
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'updated_at' => now(),
            ]);
            SendAccountMail::deliver($email, 'Verify your AssocMap membership claim', 'Confirm your membership claim within 24 hours using this link.',
                SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]));
        }, 3);
    }

    public function matchingMembers(string $associationId, array $name): Builder
    {
        $middle = Str::lower(Str::squish($name['middle_name'] ?? ''));

        return Membership::query()->where('association_id', $associationId)->currentOn(now('Asia/Manila')->toDateString())
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'))
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [Str::lower(Str::squish($name['first_name']))])
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [Str::lower(Str::squish($name['last_name']))])
            ->when($middle !== '', fn (Builder $query) => $query->whereRaw('LOWER(TRIM(middle_name)) = ?', [$middle]));
    }

    /** @param array{membership_id: string, email: string} $approval */
    public function approve(User $actor, string $id, array $approval): void
    {
        $email = Str::lower(trim($approval['email']));
        DB::transaction(function () use ($actor, $id, $approval, $email): void {
            $admin = User::query()->sharedLock()->find($actor->id);
            abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
            $claim = MembershipClaim::query()->whereNull('completed_at')->lockForUpdate()->findOrFail($id);
            if ($claim->email !== $email) {
                throw ValidationException::withMessages(['email' => 'Confirm the mailbox submitted on this request.']);
            }
            $member = $this->unclaimedMatches($claim)->lockForUpdate()->find($approval['membership_id']);
            if (! $member) {
                throw ValidationException::withMessages(['membership_id' => 'Select a current, unclaimed matching roster entry.']);
            }

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $id)->update([
                'membership_id' => $member->id, 'approved_by' => $admin->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'updated_at' => now(),
            ]);
            SendAccountMail::deliver($email, 'Verify your AssocMap membership claim', 'Confirm your membership claim within 24 hours using this link.',
                SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]));
        }, 3);
    }

    public function valid(string $token): Builder
    {
        return MembershipClaim::query()->where(fn ($query) => $query->whereNotNull('approved_by')
            ->orWhere('review_reason', 'Automatic roster match'))->whereNotNull('membership_id')->whereNull('completed_at')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now());
    }

    public function complete(string $token, User $actor): void
    {
        try {
            DB::transaction(function () use ($token, $actor): void {
                $owner = User::query()->lockForUpdate()->find($actor->id);
                $claim = $this->valid($token)->lockForUpdate()->firstOrFail();
                $this->authorizeCompletion($claim, $owner);

                if ($claim->review_reason === 'Automatic roster match') {
                    $matches = $this->matchingMembers($claim->association_id, $claim->only(['first_name', 'middle_name', 'last_name']))->lockForUpdate()->limit(2)->get();
                    $match = $matches->first();
                    if ($matches->count() !== 1 || $match->id !== $claim->membership_id
                        || ! $match->contact_email || Str::lower(trim($match->contact_email)) !== $claim->email) {
                        throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Contact your association.']);
                    }
                }

                $eligible = $this->unclaimedMatches($claim);
                $this->lockRegistryMatches($eligible->findOrFail($claim->membership_id), $owner);
                $member = $eligible->lockForUpdate()->findOrFail($claim->membership_id);
                if (Membership::query()->where('user_id', $owner->id)->where('association_id', '!=', $member->association_id)
                    ->currentOn(now('Asia/Manila')->toDateString())->exists()) {
                    throw ValidationException::withMessages(['claim' => 'This account already has a current association membership.']);
                }

                $owner->forceFill(['email_verified_at' => $owner->email_verified_at ?? now()])->save();

                $member->user_id = $owner->id;
                $member->save();
                DB::table('membership_claims')->where('id', $claim->id)->update([
                    'token_hash' => null, 'completed_at' => now(), 'updated_at' => now(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Sign in if you already have an account or contact the administrator.']);
        }
    }

    private function authorizeCompletion(MembershipClaim $claim, ?User $owner): void
    {
        $matchesRequester = ! $claim->requested_by || $claim->requested_by === $owner?->id;
        abort_unless($matchesRequester && $this->ownsActiveMailbox($owner, $claim->email), 403);
    }

    private function ownsActiveMailbox(?User $owner, string $email): bool
    {
        return $owner?->role === AccountRole::AssociationMember && $owner->status === AccountStatus::Active
            && Str::lower($owner->email) === $email;
    }

    private function unclaimedMatches(MembershipClaim $claim): Builder
    {
        Association::query()->whereNull('archived_at')->sharedLock()->findOrFail($claim->association_id);

        return $this->matchingMembers($claim->association_id, $claim->only(['first_name', 'middle_name', 'last_name']))->whereNull('user_id');
    }

    private function lockRegistryMatches(Membership $member, ?User $owner): void
    {
        $registry = array_filter($member->only(['fishr_number', 'rsbsa_number']), fn ($number) => $number !== null);
        if ($registry === []) {
            return;
        }

        // Lock matching entries in the same order so simultaneous claims see the first linked account.
        $owners = Membership::query()->where(function (Builder $query) use ($registry): void {
            foreach ($registry as $column => $number) {
                $query->orWhere($column, $number);
            }
        })->orderBy('id')->lockForUpdate()->pluck('user_id');

        if ($owners->contains(fn ($id) => $id !== null && $id !== $owner?->id)) {
            throw ValidationException::withMessages(['claim' => 'This roster identity is linked to an existing account. Contact the administrator to claim it with that account.']);
        }
    }

    private function createAccount(string $email, Membership $member, string $password, bool $active): User
    {
        $owner = new User;
        $owner->forceFill([
            'first_name' => $member->first_name, 'middle_name' => $member->middle_name, 'last_name' => $member->last_name,
            'email' => $email, 'password' => $password, 'email_verified_at' => now(),
            'role' => AccountRole::AssociationMember, 'status' => $active ? AccountStatus::Active : AccountStatus::Invited,
        ])->save();

        return $owner;
    }
}
