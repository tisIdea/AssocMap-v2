<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\Association;
use App\Models\Membership;
use App\Models\MembershipApplication;
use App\Models\MembershipClaim;
use App\Models\User;
use App\Support\RosterIdentity;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

class MembershipClaims
{
    public function __construct(private MembershipEligibility $eligibility) {}

    private const MEMBER_SEND_LIMIT = 5;

    private const IP_SEND_LIMIT = 20;

    private const CODE_ATTEMPT_LIMIT = 5;

    private const FISHR_ATTEMPT_LIMIT = 5;

    private const FISHR_WINDOW_SECONDS = 900;

    public function trackingAccess(MembershipApplication $application, ?User $actor = null): string
    {
        if ($application->status !== 'approved') {
            return in_array($application->status, ['declined', 'withdrawn'], true) ? 'unavailable' : 'awaiting_approval';
        }

        $today = now('Asia/Manila')->toDateString();
        $member = Membership::query()->currentOn($today)->where('association_id', $application->association_id)
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'))
            ->find($application->membership_id);
        if (! $member) {
            return 'unavailable';
        }

        $activation = DB::table('membership_activations')->where('membership_id', $member->id)
            ->first(['user_id', 'pending_approval']);
        if ($activation?->pending_approval) {
            return $this->pendingActivations()->where('memberships.id', $member->id)->exists()
                ? 'pending_review' : 'unavailable';
        }
        if ($activation?->user_id && $activation->user_id !== $member->user_id) {
            return 'unavailable';
        }
        if ($member->user_id) {
            $user = $member->user;

            return $user && ! $user->activation_rejected_at && app(AssociationAccountAccess::class)
                ->memberships($user)->whereKey($member->id)->exists() ? 'active' : 'unavailable';
        }

        if (! $this->hasActivationIdentity($member, $today)
            || $this->activationMatches($member->getAttributes())->count() !== 1) {
            return 'unavailable';
        }
        if (! $actor && $this->canLinkAccount($member, null)) {
            return 'claimable';
        }

        // A returning registry owner may link an existing account even when new activation is blocked.
        $email = $this->rosterEmail($member);
        if (! $email) {
            return 'unavailable';
        }
        $owner = $actor ?? User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $owner || ! $this->ownsActiveMailbox($owner, $email) || ! $owner->hasVerifiedAssociationIdentity()
            || ! $this->canLinkAccount($member, $owner->id)
            || $this->matchingMembers($member->association_id, $member->getAttributes())->count() !== 1) {
            return 'unavailable';
        }

        $claim = MembershipClaim::query()->where('association_id', $member->association_id)->where('email', $email)->first();

        return $claim && ! $this->canReplaceClaim($claim, $owner->id) ? 'unavailable' : 'linkable';
    }

    private function hasActivationIdentity(Membership $member, string $today): bool
    {
        return $member->birth_date && $member->birth_date->toDateString() <= MembershipDemographics::latestAdultBirthDate($today)
            && RosterIdentity::key($member->getAttributes()) === $member->identity_key;
    }

    private function canLinkAccount(Membership $member, ?string $userId): bool
    {
        if ($this->eligibility->hasOtherRegistryAccount($member->getAttributes(), $userId)) {
            return false;
        }

        try {
            $this->requireEligibleLink($member, $userId, 'activation');
        } catch (ValidationException) {
            return false;
        }

        return true;
    }

    public function canReturnTo(MembershipApplication $application, string $access): bool
    {
        return $application->status === 'approved' && $application->membership_id && $access !== 'pending_review'
            && $this->returnDestinations($application->association_id, false)->whereKey($application->membership_id)->exists();
    }

    public function returnMember(array $data, array $context): void
    {
        if (! isset($context['target']) || ($context['version'] ?? null) !== $data['context']
            || $context['expires'] <= now()->timestamp) {
            $this->denyReturn();
        }
        DB::transaction(function () use ($data, $context) {
            $owner = $this->formerOwner($data['email']);
            if (! Hash::check($data['password'], $owner->password)) {
                $this->denyReturn();
            }
            $target = $context['target'];
            [$member, $prior] = $this->returnRecords($owner, $target, $data['birth_date']);
            $this->applyReturn($owner, $member, $prior, $target['application_id']);
        }, 3);
    }

    public function importedCandidates(User $admin, array $data): array
    {
        return DB::transaction(function () use ($admin, $data) {
            $this->requireReturnAdmin($admin);
            $owner = $this->formerOwner($data['email'], true);
            $prior = $this->previousPeriod($owner);
            $members = $this->returnDestinations($data['association_id'], true)
                ->where('identity_key', $prior->identity_key)->where('birth_date', $prior->birth_date?->toDateString())
                ->where(fn (Builder $query) => $query->matchingRosterName(addcslashes($data['search'], '\\%_')))
                ->limit(2)->get();
            $member = $members->first();
            if ($members->count() !== 1 || ! $this->matchesPrior($member, $prior) || ! $this->canLinkAccount($member, $owner->id)) {
                return [];
            }

            return [['id' => $member->id, 'name' => $member->full_name]];
        });
    }

    public function reviewReturn(User $admin, array $data): array
    {
        return DB::transaction(function () use ($admin, $data) {
            $this->requireReturnAdmin($admin);
            $owner = $this->formerOwner($data['email'], true);
            $target = match ($data['source']) {
                'online' => $this->approvedReturn($data['tracking_number'], true),
                'imported' => ['association_id' => $data['association_id'], 'membership_id' => $data['membership_id'], 'application_id' => null],
                default => $this->denyReturn(true),
            };
            [$member, $prior, $revision] = $this->returnRecords($owner, $target, $data['birth_date'], $admin);

            return $target + [
                'owner' => $owner->id, 'email' => $owner->email, 'admin' => $admin->id, 'revision' => $revision, 'token' => (string) Str::uuid(),
                'summary' => [
                    'Existing account' => $owner->email,
                    'Previous association' => $prior->association->name,
                    'Previous membership' => ($prior->archived_on ? 'Archived' : 'Ended').' · '.$prior->ended_on->format('M j, Y'),
                    'New association' => $member->association->name,
                    'New membership' => $member->full_name.' · Joined '.$member->joined_on->format('M j, Y'),
                    'Membership source' => $target['application_id'] ? 'Online Application' : 'Imported Roster',
                    'Resulting role' => 'Member',
                    'Account restrictions' => $owner->status === AccountStatus::Suspended ? 'Suspended · Sign-in remains blocked' : 'No separate suspension',
                ],
            ];
        }, 3);
    }

    public function confirmReturn(User $admin, ?array $review, array $data): void
    {
        DB::transaction(function () use ($admin, $review, $data) {
            $this->requireReturnAdmin($admin);
            if (! $review || $review['admin'] !== $admin->id || $review['token'] !== $data['token']
                || empty($data['identity_checked']) || empty($data['ownership_checked']) || blank($data['reason'] ?? null)) {
                $this->denyReturn(true);
            }
            $owner = $this->formerOwner($review['email'], true);
            [$member, $prior, $revision] = $this->returnRecords($owner, $review, null, $admin);
            if ($review['owner'] !== $owner->id || ! hash_equals($review['revision'], $revision)) {
                $this->denyReturn(true);
            }
            $this->applyReturn($owner, $member, $prior, $review['application_id'], $admin, $data['reason']);
        }, 3);
    }

    private function requireReturnAdmin(User $admin): void
    {
        $current = User::query()->sharedLock()->find($admin->id);
        abort_unless($current?->can('manageAccounts', User::class) && $current->access_version === $admin->access_version, 403);
    }

    private function formerOwner(string $email, bool $assisted = false): User
    {
        $owners = User::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->limit(2)->lockForUpdate()->get();
        $owner = $owners->first();
        if ($owners->count() !== 1 || $owner->role !== AccountRole::AssociationMember || ! $owner->hasVerifiedAssociationIdentity()
            || $owner->activation_rejected_at || $owner->status === AccountStatus::Invited) {
            $this->denyReturn($assisted);
        }

        return $owner;
    }

    private function approvedReturn(string $tracking, bool $assisted = false): array
    {
        $parts = explode('-', strtoupper($tracking));
        $secret = array_pop($parts);
        $app = MembershipApplication::query()->where('tracking_number', implode('-', $parts))->where('status', 'approved')
            ->first(['id', 'association_id', 'membership_id', 'tracking_access_hash']);
        if (! $app?->tracking_access_hash || ! Hash::check($secret, $app->tracking_access_hash)) {
            $this->denyReturn($assisted);
        }

        return ['application_id' => $app->id, 'association_id' => $app->association_id, 'membership_id' => $app->membership_id,
            'receipt' => hash('sha256', implode('-', $parts).'|'.$app->tracking_access_hash)];
    }

    private function returnDestinations(string $association, bool $imported): Builder
    {
        $today = now('Asia/Manila')->toDateString();
        $query = Membership::query()->currentOn($today)->where('association_id', $association)->whereNull('user_id')
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'))
            ->whereNull('restored_from_id')->where('position', Membership::MEMBER)
            ->whereHas('associationRole', fn (Builder $query) => $query->where('code', Membership::MEMBER))
            ->whereDoesntHave('officerTerms', fn (Builder $query) => $query->whereNull('ends_on')->orWhere('ends_on', '>', $today))
            ->whereNotExists(fn (QueryBuilder $query) => $query->from('membership_activations')
                ->whereColumn('membership_id', 'memberships.id')->whereNotNull('user_id'));
        if ($imported) {
            $query->whereNotExists(fn (QueryBuilder $query) => $query->from('membership_applications')
                ->whereColumn('membership_id', 'memberships.id'));
        }

        return $query;
    }

    private function previousPeriod(User $owner, bool $assisted = true): Membership
    {
        $prior = Membership::query()->where('user_id', $owner->id)->whereNotNull('ended_on')
            ->orderByDesc('ended_on')->lockForUpdate()->first();
        if (! $prior) {
            $this->denyReturn($assisted);
        }

        return $prior;
    }

    private function matchesPrior(Membership $member, Membership $prior): bool
    {
        if ($prior->ended_on->gt($member->joined_on) || $prior->identity_key !== $member->identity_key
            || $prior->identity_key !== RosterIdentity::key($prior->getAttributes())
            || $prior->birth_date?->toDateString() !== $member->birth_date?->toDateString()
            || ! $this->hasActivationIdentity($member, now('Asia/Manila')->toDateString())) {
            return false;
        }
        foreach (MembershipEligibility::REGISTRIES as $field) {
            $old = MembershipEligibility::registryNumber($prior->$field);
            $new = MembershipEligibility::registryNumber($member->$field);
            if ($old !== null && $new !== null && $old !== $new) {
                return false;
            }
        }

        return true;
    }

    private function returnRecords(User $owner, array $target, ?string $birthDate, ?User $admin = null): array
    {
        $association = Association::query()->whereNull('archived_at')->lockForUpdate()->find($target['association_id']);
        $app = $target['application_id'] ? MembershipApplication::query()->where('status', 'approved')
            ->where('association_id', $target['association_id'])->where('membership_id', $target['membership_id'])
            ->lockForUpdate()->find($target['application_id'], ['id', 'first_name', 'middle_name', 'last_name', 'suffix',
                'birth_date', 'tracking_number', 'tracking_access_hash', 'revision', 'distinct_identity_review']) : null;
        $member = $this->returnDestinations($target['association_id'], ! $target['application_id'])->lockForUpdate()->find($target['membership_id']);
        $this->eligibility->lockWrites();
        if ((! $admin && ($app?->revision !== $target['revision']
            || DB::table('membership_activations')->where('membership_id', $target['membership_id'])->where('pending_approval', true)->exists()))
            || ! $association || ! $member || ($birthDate !== null && $member->birth_date?->toDateString() !== $birthDate)
            || ($target['application_id'] && ! $this->matchesApproval($member, $app, $target['receipt']))
            || ! $this->canLinkAccount($member, $owner->id)) {
            $this->denyReturn((bool) $admin);
        }
        $prior = $this->previousPeriod($owner, (bool) $admin);
        if (! $this->matchesPrior($member, $prior)) {
            $this->denyReturn((bool) $admin);
        }
        $member->setRelation('association', $association);
        $revision = hash('sha256', json_encode([$admin?->access_version, $owner->access_version, $owner->status,
            $owner->membership_access_revoked_at, $member->getAttributes(), $prior->getAttributes(), $app?->revision, $app?->distinct_identity_review,
            $association->name, $prior->association->name], JSON_THROW_ON_ERROR));

        return [$member, $prior, $revision];
    }

    private function matchesApproval(Membership $member, ?MembershipApplication $app, string $receipt): bool
    {
        return $app?->tracking_access_hash && hash_equals($receipt, hash('sha256', $app->tracking_number.'|'.$app->tracking_access_hash))
            && $member->identity_key === RosterIdentity::key($app->getAttributes())
            && $app->birth_date === $member->birth_date?->toDateString();
    }

    private function applyReturn(User $owner, Membership $member, Membership $prior, ?string $application, ?User $admin = null, ?string $reason = null): void
    {
        $member->forceFill(['user_id' => $owner->id])->save();
        $owner->membership_access_revoked_at = null;
        $owner->access_version = (string) Str::uuid();
        $owner->setRememberToken(Str::random(60));
        $owner->save();
        DB::table('membership_activations')->where('membership_id', $member->id)->whereNull('user_id')->delete();
        DB::table('membership_claims')->where('membership_id', $member->id)->update(['token_hash' => null]);
        AccountAudit::lifecycle('returning_member_linked', $admin?->id ?? $owner->id, $owner->id, $application, $member->id, $reason, [
            'status' => $owner->status->value, 'assisted' => (bool) $admin, 'source' => $application ? 'online' : 'imported',
            'previous_membership_id' => $prior->id, 'previous_association_id' => $prior->association_id,
            'association_id' => $member->association_id, 'identity_checked' => (bool) $admin, 'ownership_checked' => (bool) $admin,
        ]);
    }

    private function denyReturn(bool $assisted = false): never
    {
        throw ValidationException::withMessages(['returning' => $assisted
            ? 'Unable to link this membership. Check the account, membership and identity evidence, then start a new review.'
            : 'Unable to link this membership. Check your details or ask an administrator for identity review.']);
    }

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
        if (! $this->hasActivationIdentity($member, now('Asia/Manila')->toDateString()) || ! $this->canLinkAccount($member, null)) {
            throw $this->activationUnavailable();
        }

        $email = $this->rosterEmail($member);

        return [
            'identity_version' => 2, 'activation_revision' => (int) $member->activation_revision,
            'match' => $details,
            'membership_id' => $member->id,
            'roster_email' => $email,
            'email_conflict' => RosterMailboxes::conflicts($member, $email),
            'can_use_fishr' => blank($member->contact_email) && MembershipEligibility::registryNumber($member->fishr_number) !== null,
            'has_roster_email' => filled($member->contact_email),
            'roster_phone' => $this->rosterPhone($member),
            'request_id' => (string) Str::uuid7(),
            'started_at' => now()->timestamp,
        ];
    }

    public function verifyFishR(array $activation, string $number): string
    {
        if (empty($activation['can_use_fishr']) || isset($activation['channel'])) {
            throw $this->activationUnavailable();
        }

        $proof = DB::transaction(function () use ($activation, $number): ?string {
            $member = $this->lockActivationMember($activation);
            $key = 'membership-activation:fishr:'.$member->id;
            if (RateLimiter::tooManyAttempts($key, self::FISHR_ATTEMPT_LIMIT)) {
                throw new TooManyRequestsHttpException(RateLimiter::availableIn($key));
            }

            $registered = MembershipEligibility::registryNumber($member->fishr_number);
            if (filled($member->contact_email) || $registered === null
                || ! hash_equals($registered, MembershipEligibility::registryNumber($number) ?? '')) {
                // Commit the failed attempt when the cache shares this database connection.
                RateLimiter::hit($key, self::FISHR_WINDOW_SECONDS);

                return null;
            }

            return $this->fishRProof($member, $registered);
        });

        if ($proof === null) {
            throw ValidationException::withMessages(['activation' => 'We could not verify those details. Try again or request administrator review.']);
        }

        return $proof;
    }

    private function fishRProof(Membership $member, string $number): string
    {
        return hash_hmac('sha256', 'fishr:'.$member->id.':'.$member->activation_revision.':'.$number, config('app.key'));
    }

    public function restartActivation(?array $activation): void
    {
        if (($activation['channel'] ?? null) === 'email') {
            self::challenge($activation)->whereNull('user_id')->where('pending_approval', false)
                ->update(['code_hash' => null]);
        }
    }

    public function sendActivationCode(array $activation, string $ip): void
    {
        $recipient = $this->activationEmail($activation);
        $memberKey = 'membership-activation:member:'.$activation['membership_id'];
        $ipKey = 'membership-activation:ip:'.hash('sha256', $ip);
        $recipientKey = 'membership-activation:destination:'.hash('sha256', $recipient);

        try {
            Cache::lock($ipKey.':lock', 30)->block(3, fn () => Cache::lock($recipientKey.':lock', 30)->block(3, fn () => $this->issueActivationCode($activation, $recipient, [
                $memberKey => self::MEMBER_SEND_LIMIT, $ipKey => self::IP_SEND_LIMIT,
                $recipientKey => self::MEMBER_SEND_LIMIT,
            ])
            )
            );
        } catch (LockTimeoutException|TooManyRequestsHttpException $exception) {
            $this->auditActivation('throttled', $activation);
            throw $exception instanceof LockTimeoutException ? new TooManyRequestsHttpException(3) : $exception;
        }
    }

    private function activationEmail(array $activation): string
    {
        if (($activation['channel'] ?? null) !== 'email' || ! filled($activation['email'] ?? null)
            || ! empty($activation['email_conflict'])
            || (! isset($activation['fishr_proof']) && $activation['email'] !== $activation['roster_email'])) {
            throw $this->activationUnavailable();
        }

        return $activation['email'];
    }

    private function issueActivationCode(array $activation, string $recipient, array $limits): void
    {
        DB::transaction(function () use ($activation, $recipient, $limits): void {
            $member = $this->lockActivationMember($activation);
            $this->eligibility->lockWrites();
            $challenge = DB::table('membership_activations')->where('membership_id', $member->id)->first();
            $retryAfter = $challenge && $challenge->delivery_failed_at === null
                ? Carbon::parse($challenge->sent_at)->addMinute()->timestamp - now()->timestamp : 0;
            foreach ($limits as $key => $limit) {
                if (RateLimiter::tooManyAttempts($key, $limit)) {
                    $retryAfter = max($retryAfter, RateLimiter::availableIn($key));
                }
            }
            if ($retryAfter > 0) {
                throw new TooManyRequestsHttpException($retryAfter);
            }

            if (! $this->canLinkAccount($member, null)
                || RosterMailboxes::conflicts($member, $recipient)) {
                throw $this->activationUnavailable();
            }

            do {
                $code = sprintf('%06d', random_int(0, 999999));
            } while ($challenge && $this->activationCodeHash($challenge->request_id, $code) === $challenge->code_hash);

            foreach ($limits as $key => $limit) {
                RateLimiter::hit($key, 3600);
            }
            $codeHash = $this->activationCodeHash($activation['request_id'], $code);
            $sentAt = now();
            DB::table('membership_activations')->updateOrInsert(['membership_id' => $member->id], [
                'request_id' => $activation['request_id'], 'stage' => $activation['channel'],
                'code_hash' => $codeHash, 'attempts' => 0,
                'sent_at' => $sentAt->format('Y-m-d H:i:sP'),
                'expires_at' => $sentAt->copy()->addMinutes(10)->format('Y-m-d H:i:sP'),
                'delivery_failed_at' => null,
            ]);
            $message = "Your AssocMap verification code is {$code}. It expires in 10 minutes. If you did not request it, ignore this message.";
            DB::afterCommit(fn () => $this->auditActivation('code_requested', $activation));
            SendAccountMail::deliver($recipient, 'Your AssocMap verification code', $message, sensitive: true, activation: [
                'membership_id' => $member->id, 'request_id' => $activation['request_id'], 'code_hash' => $codeHash,
            ]);
        });
    }

    public function verifyActivationCode(array $activation, mixed $code): User
    {
        $this->activationEmail($activation);
        if (self::deliveryFailed($activation)) {
            throw ValidationException::withMessages(['activation' => 'Could not send the code. Try again.']);
        }

        try {
            $owner = DB::transaction(function () use ($activation, $code): ?User {
                $member = $this->lockActivationMember($activation);
                $challenge = self::challenge($activation)->whereNotNull('code_hash')->whereNull('delivery_failed_at')->lockForUpdate();
                $current = $challenge->first();
                if (! $current || $current->attempts >= self::CODE_ATTEMPT_LIMIT) {
                    return null;
                }
                if (Carbon::parse($current->expires_at)->lte(now())) {
                    $this->auditActivation('otp_expired', $activation);

                    return null;
                }
                if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code)
                    || ! hash_equals($current->code_hash, $this->activationCodeHash($activation['request_id'], $code))) {
                    $challenge->increment('attempts');

                    return null;
                }

                $owner = $this->linkActivationAccount($activation, $member);
                $member->forceFill(['contact_email' => $owner->email])->save();
                AccountAudit::lifecycle('membership_activated', $owner->id, $owner->id, member: $member->id, changes: [
                    'channel' => $activation['channel'], 'request_id' => $activation['request_id'],
                    'fishr_matched' => isset($activation['fishr_proof']),
                ]);
                $challenge->update(['code_hash' => null, 'user_id' => $owner->id]);
                SendAccountMail::deliver($owner->email, 'Your AssocMap account is active',
                    'Your Association Account is ready. Use this email and your chosen password to sign in.',
                    SendAccountMail::linkTo('account.login', []));

                return $owner;
            }, 3);
        } catch (UniqueConstraintViolationException|ValidationException) {
            $owner = null;
        }

        $this->auditActivation($owner ? 'verification_succeeded' : 'verification_failed', $activation);
        if (! $owner) {
            throw ValidationException::withMessages(['activation' => 'The code or sign-up could not be verified. Request another code or contact your association.']);
        }

        $this->auditActivation('activated', $activation);

        return $owner;
    }

    public function requestManualActivation(array $activation, bool $contactsUnavailable): void
    {
        if (($activation['channel'] ?? null) !== 'manual') {
            throw $this->activationUnavailable();
        }

        try {
            DB::transaction(function () use ($activation, $contactsUnavailable): void {
                $member = $this->lockActivationMember($activation);
                if ($activation['roster_email'] !== null && ! $contactsUnavailable
                    && ! RosterMailboxes::conflicts($member, $activation['roster_email'])) {
                    throw ValidationException::withMessages(['activation' => 'Confirm that you cannot access the email on file.']);
                }

                $owner = $this->linkActivationAccount($activation, $member);
                DB::table('membership_activations')->updateOrInsert(['membership_id' => $member->id], [
                    'request_id' => $activation['request_id'], 'stage' => 'manual', 'user_id' => $owner->id,
                    'code_hash' => null, 'attempts' => 0, 'sent_at' => now(), 'expires_at' => now(),
                    'delivery_failed_at' => null, 'pending_approval' => true,
                    'roster_email_before_approval' => $activation['roster_email'],
                    'roster_phone_at_review' => $activation['roster_phone'],
                    'roster_identity_at_verification' => $this->rosterIdentitySnapshot($member),
                ]);
                AccountAudit::lifecycle('activation_requested', $owner->id, $owner->id, member: $member->id, changes: ['request_id' => $activation['request_id']]);
                DB::afterCommit(fn () => $this->auditActivation('activated_pending_approval', $activation));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw $this->activationUnavailable();
        } catch (ValidationException $exception) {
            throw isset($exception->errors()['membership']) ? $this->activationUnavailable() : $exception;
        }
    }

    private function linkActivationAccount(array $activation, Membership $member): User
    {
        $this->eligibility->lockWrites();
        $this->requireEligibleLink($member, null, 'activation', 'Sign-up is unavailable for these details. Contact your association.');
        if ($this->eligibility->hasOtherRegistryAccount($member->getAttributes(), null)) {
            throw $this->activationUnavailable();
        }
        if (RosterMailboxes::conflicts($member, $activation['email'])
            || ($activation['channel'] === 'manual' && $activation['email'] === $activation['roster_email'])) {
            throw $this->activationUnavailable();
        }

        $owner = $this->createAccount($activation['email'], $member, $activation['password_hash'], $activation['channel']);
        $member->forceFill(['user_id' => $owner->id])->save();

        return $owner;
    }

    private function lockActivationMember(array $activation): Membership
    {
        $details = $activation['match'];
        if ($details['birth_date'] > MembershipDemographics::latestAdultBirthDate(now('Asia/Manila')->toDateString())) {
            throw $this->activationUnavailable();
        }

        Association::query()->whereNull('archived_at')->sharedLock()->find($details['association_id'])
            ?? throw $this->activationUnavailable();
        $members = $this->activationMatches($details)->orderBy('id')->lockForUpdate()->limit(2)->get();
        $member = $members->first();
        if ($members->count() !== 1 || (int) $member->activation_revision !== ($activation['activation_revision'] ?? 0) || $member->id !== $activation['membership_id'] || $member->user_id !== null
            || RosterIdentity::key($member->getAttributes()) !== $member->identity_key
            || $this->rosterEmail($member) !== $activation['roster_email']
            || filled($member->contact_email) !== $activation['has_roster_email']
            || $this->rosterPhone($member) !== $activation['roster_phone']
            || DB::table('membership_activations')->where('membership_id', $member->id)->whereNotNull('user_id')->exists()) {
            throw $this->activationUnavailable();
        }

        if (isset($activation['fishr_proof'])) {
            $number = MembershipEligibility::registryNumber($member->fishr_number);
            if (filled($member->contact_email) || $number === null
                || ! hash_equals($this->fishRProof($member, $number), $activation['fishr_proof'])) {
                throw $this->activationUnavailable();
            }
        }

        return $member;
    }

    private function activationMatches(array $details): Builder
    {
        return Membership::query()->where('association_id', $details['association_id'])
            ->where('identity_key', RosterIdentity::key($details))
            ->where('birth_date', $details['birth_date'])->currentOn(now('Asia/Manila')->toDateString())
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'));
    }

    private function rosterIdentitySnapshot(Membership $member): string
    {
        return hash('sha256', RosterIdentity::key($member->getAttributes()).'|'.$member->birth_date?->toDateString());
    }

    private function rosterPhone(Membership $member): ?string
    {
        $number = preg_replace('/[\s().-]+/', '', trim($member->contact_number ?? ''));

        return preg_match('/\A(?:\+?63|0)?(9[0-9]{9})\z/', $number, $matches)
            ? '+63'.$matches[1]
            : null;
    }

    private function rosterEmail(Membership $member): ?string
    {
        $email = RosterMailboxes::normalize($member->contact_email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function activationUnavailable(): ValidationException
    {
        return ValidationException::withMessages(['activation' => 'Sign-up is unavailable for these details. Contact your association.']);
    }

    private function activationCodeHash(string $requestId, string $code): string
    {
        return hash_hmac('sha256', $requestId.':'.$code, config('app.key'));
    }

    private static function challenge(array $activation): QueryBuilder
    {
        return DB::table('membership_activations')->where('membership_id', $activation['membership_id'])
            ->where('request_id', $activation['request_id'])->where('stage', $activation['channel']);
    }

    public static function deliveryFailed(array $activation): bool
    {
        return self::challenge($activation)->whereNotNull('delivery_failed_at')->exists();
    }

    private function auditActivation(string $event, array $activation): void
    {
        rescue(fn () => Log::info('Membership activation '.$event, [
            'membership_id' => $activation['membership_id'],
            'channel' => $activation['channel'],
            'request_id' => $activation['request_id'],
            'email' => AccountAudit::maskEmail($activation['email']),
        ]), report: false);
    }

    public function adminQueueClaims(?string $state): Builder
    {
        $claims = MembershipClaim::query()->openForAdmin();
        if ($state === 'awaiting-confirmation') {
            return $claims->whereNotNull('membership_claims.approved_by');
        }

        // Show an overlapping request in the account approval list while approval is pending.
        $matchingApproval = $this->pendingActivations()->select('membership_activations.user_id')
            ->where(function (QueryBuilder $match): void {
                $match->whereColumn('membership_claims.requested_by', 'membership_activations.user_id')
                    ->orWhere(function (QueryBuilder $guestClaim): void {
                        $guestClaim->whereNull('membership_claims.requested_by')
                            ->whereColumn('membership_claims.association_id', 'memberships.association_id')
                            ->whereRaw('LOWER(membership_claims.email) = LOWER(users.email)');
                    });
            });

        if ($state === 'needs-review') {
            return $claims->needsReview()->whereNotExists($matchingApproval);
        }

        return $claims->where(fn (Builder $claim) => $claim->whereNotNull('membership_claims.approved_by')
            ->orWhereNotExists($matchingApproval));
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
            ->whereNull('associations.archived_at')->where('membership_activations.pending_approval', true)
            ->whereNull('membership_activations.approved_by')
            ->where('users.status', AccountStatus::Invited->value)->where('users.role', AccountRole::AssociationMember->value)
            ->whereNull('users.activation_rejected_at')
            ->where(fn (QueryBuilder $query) => $query->where('membership_activations.stage', 'manual')->orWhereNotNull('users.email_verified_at'));
    }

    public function pendingClaim(string $id): MembershipClaim
    {
        return $this->adminQueueClaims('needs-review')->whereKey($id)
            ->firstOrFail(['membership_claims.id', 'membership_claims.first_name', 'membership_claims.middle_name',
                'membership_claims.last_name', 'membership_claims.email', 'membership_claims.requested_by',
                'membership_claims.association_id', 'membership_claims.review_reason', 'associations.name as association_name']);
    }

    public function eligibleCandidates(MembershipClaim $claim): Collection
    {
        return $this->matchingMembers($claim->association_id, $claim->only(['first_name', 'middle_name', 'last_name']))
            ->whereNull('user_id')->orderBy('id')->get()->filter(fn (Membership $member) => $this->canLinkAccount($member, $claim->requested_by));
    }

    public function cancelPending(array $data, ?User $admin = null, ?string $membership = null): void
    {
        DB::transaction(function () use ($data, $admin, $membership) {
            if ($admin) {
                $staff = User::query()->sharedLock()->findOrFail($admin->id);
                abort_unless($staff->is_active && $staff->staff_role === 'system_admin' && $staff->access_version === $admin->access_version, 403);
            }
            $ownerId = $admin ? DB::table('membership_activations')->where('membership_id', $membership)->where('request_id', $data['request_id'])->value('user_id') :
                User::query()->whereRaw('lower(email)=?', [Str::lower($data['email'])])->value('id');
            $owner = $ownerId ? User::query()->lockForUpdate()->find($ownerId) : null;
            if (! $owner || $owner->role !== AccountRole::AssociationMember || $owner->status !== AccountStatus::Invited ||
                (! $admin && ! Hash::check($data['password'], $owner->password))) {
                throw $this->activationUnavailable();
            }
            $activation = DB::table('membership_activations')->where('user_id', $owner->id)->where('pending_approval', true)->lockForUpdate()->first();
            if (! $activation || ($admin && ($activation->request_id !== $data['request_id'] || $activation->membership_id !== $membership))) {
                throw $this->activationUnavailable();
            }
            $member = Membership::query()->where('user_id', $owner->id)->lockForUpdate()->findOrFail($activation->membership_id);
            if (! $admin && $member->birth_date?->toDateString() !== $data['birth_date']) {
                throw $this->activationUnavailable();
            }
            $member->forceFill(['user_id' => null, 'activation_revision' => $member->activation_revision + 1])->save();
            $owner->forceFill(['status' => AccountStatus::Suspended, 'activation_rejected_at' => now(), 'email' => $owner->id.'@cancelled.invalid',
                'email_verified_at' => null, 'password' => Str::random(64), 'remember_token' => Str::random(60), 'access_version' => (string) Str::uuid()])->save();
            DB::table('membership_activations')->where('request_id', $activation->request_id)->where('membership_id', $member->id)->delete();
            AccountAudit::lifecycle('activation_'.($data['action'] ?? 'cancel'), $admin?->id ?? $owner->id, $owner->id, member: $member->id, reason: $data['reason'],
                changes: ['request_id' => $activation->request_id, 'stage' => $activation->stage]);
        }, 3);
    }

    public function reviewActivation(User $actor, string $membershipId, bool $approve, ?string $requestId = null): void
    {
        DB::transaction(function () use ($actor, $membershipId, $approve, $requestId): void {
            $admin = User::query()->sharedLock()->find($actor->id);
            abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
            $associationId = Membership::query()->findOrFail($membershipId)->association_id;
            Association::query()->whereNull('archived_at')->sharedLock()->findOrFail($associationId);
            $member = Membership::query()->currentOn(now('Asia/Manila')->toDateString())
                ->where('association_id', $associationId)
                ->lockForUpdate()->findOrFail($membershipId);
            $pending = DB::table('membership_activations')->where('membership_id', $member->id)
                ->where('user_id', $member->user_id)->where('pending_approval', true);
            $activation = (clone $pending)->lockForUpdate()->first() ?? abort(404);
            abort_if($requestId !== null && $activation->request_id !== $requestId, 409);
            $owner = User::query()->lockForUpdate()->findOrFail($member->user_id);
            abort_unless($this->pendingActivations()->where('memberships.id', $member->id)->exists(), 404);
            $manual = $activation->stage === 'manual';
            abort_unless(($manual || $owner->email_verified_at) && $owner->status === AccountStatus::Invited
                && $owner->role === AccountRole::AssociationMember, 409);
            $old = $activation->roster_email_before_approval;
            $new = $owner->email;
            $context = [
                'membership_id' => $member->id, 'request_id' => $activation->request_id, 'actor_id' => $admin->id,
                'old_email' => AccountAudit::maskEmail($old), 'new_email' => AccountAudit::maskEmail($new),
            ];

            if ($approve) {
                $this->eligibility->lockWrites();
                $this->requireEligibleLink($member, $owner->id, 'activation');
                if ($this->eligibility->hasOtherRegistryAccount($member->getAttributes(), $owner->id)) {
                    throw $this->activationUnavailable();
                }
                $birthDate = $member->birth_date?->toDateString();
                if ($birthDate === null || $birthDate > MembershipDemographics::latestAdultBirthDate(now('Asia/Manila')->toDateString())) {
                    throw ValidationException::withMessages(['birth_date' => 'The member must be at least 18 years old to activate an account.']);
                }

                abort_unless(($manual ? $old : ($old ?? $new)) === $this->rosterEmail($member)
                    && ! RosterMailboxes::conflicts($member, $new)
                    && (! $manual || $activation->roster_phone_at_review === $this->rosterPhone($member))
                    && ($activation->roster_identity_at_verification === null
                        || $activation->roster_identity_at_verification === $this->rosterIdentitySnapshot($member)), 409);
                $member->forceFill(['contact_email' => $new])->save();
                $owner->forceFill(['status' => AccountStatus::Active] + ($manual ? ['roster_identity_verified_at' => now()] : []))->save();
                $pending->update([
                    'pending_approval' => false, 'approved_by' => $admin->id,
                    'roster_email_before_approval' => null, 'roster_identity_at_verification' => null, 'roster_phone_at_review' => null,
                ]);
                SendAccountMail::deliverMessage($new, new AccountMessage(
                    'Your AssocMap account has been approved',
                    'Your Association Account is active. You can now sign in with this email address and the password you chose at sign-up.',
                    SendAccountMail::linkTo('account.login', []),
                    'Sign in',
                ));
            } else {
                $member->forceFill(['user_id' => null, 'activation_revision' => (int) $member->activation_revision + 1])->save();
                $owner->forceFill([
                    'status' => AccountStatus::Suspended, 'activation_rejected_at' => now(),
                    'email' => $owner->id.'@rejected.invalid', 'email_verified_at' => null,
                ])->save();
                $pending->delete();
            }

            AccountAudit::lifecycle($approve ? 'activation_approved' : 'activation_rejected', $admin->id, $owner->id, member: $member->id, changes: ['request_id' => $activation->request_id]);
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
            if (! $this->canLinkAccount($member, $actor?->id)) {
                return;
            }

            DB::table('membership_claims')->insertOrIgnore($name + [
                'id' => (string) Str::uuid7(),
                'association_id' => $associationId, 'email' => $email,
                'requested_by' => $actor?->id, 'review_reason' => 'Automatic roster match',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $claim = MembershipClaim::query()->where('association_id', $associationId)
                ->where('email', $email)->lockForUpdate()->first();
            if (! $claim || ! $this->canReplaceClaim($claim, $actor?->id)) {
                return;
            }

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $claim->id)->update($name + [
                'membership_id' => $member->id, 'requested_by' => $actor?->id,
                'approved_by' => null, 'review_reason' => 'Automatic roster match',
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(24)->toIso8601String(), 'updated_at' => now(),
            ]);
            app(AuditRecorder::class)->record('membership.claim_requested', 'success', 'claim', $claim->id, actor: $actor);
            SendAccountMail::deliver($email, 'Verify your AssocMap membership claim', 'Confirm your membership claim within 24 hours using this link.',
                SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]));
        }, 3);
    }

    private function canReplaceClaim(MembershipClaim $claim, ?string $userId): bool
    {
        return ! $claim->completed_at && (! $claim->requested_by || $claim->requested_by === $userId);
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
            MembershipClaim::query()->whereNull('completed_at')->whereNull('approved_by')->lockForUpdate()->findOrFail($id);
            $claim = $this->pendingClaim($id);
            if ($claim->email !== $email) {
                throw ValidationException::withMessages(['email' => 'Confirm the mailbox submitted on this request.']);
            }
            $member = $this->unclaimedMatches($claim)->lockForUpdate()->find($approval['membership_id']);
            if (! $member) {
                throw ValidationException::withMessages(['membership_id' => 'Select a current, unclaimed matching roster entry.']);
            }
            $this->eligibility->lockWrites();
            $this->requireEligibleLink($member, $claim->requested_by, 'membership_id');

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $id)->update([
                'membership_id' => $member->id, 'approved_by' => $admin->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(24)->toIso8601String(), 'updated_at' => now(),
            ]);
            app(AuditRecorder::class)->record('membership.claim_approved', 'success', 'claim', $id, actor: $admin);
            SendAccountMail::deliver($email, 'Verify your AssocMap membership claim', 'Confirm your membership claim within 24 hours using this link.',
                SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]));
        }, 3);
    }

    public function valid(string $token): Builder
    {
        return MembershipClaim::query()->where(fn ($query) => $query->whereNotNull('approved_by')
            ->orWhere('review_reason', 'Automatic roster match'))->whereNotNull('membership_id')->whereNull('completed_at')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now()->toIso8601String());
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

                $member = $this->unclaimedMatches($claim)->lockForUpdate()->findOrFail($claim->membership_id);
                $this->eligibility->lockWrites();
                $this->requireEligibleLink($member, $owner->id, 'claim', 'This claim could not be linked. Contact your association.');
                // Preserve ownership of a registry identity across former memberships.
                if ($this->eligibility->hasOtherRegistryAccount($member->getAttributes(), $owner->id)) {
                    throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Contact your association.']);
                }

                abort_if(Carbon::parse($claim->expires_at)->lte(now()), 404);
                $owner->forceFill(['email_verified_at' => $owner->email_verified_at ?? now()])->save();

                AccountAudit::lifecycle('membership_claim_linked', $owner->id, $owner->id, member: $member->id, changes: ['claim_id' => $claim->id]);
                $member->user_id = $owner->id;
                $member->save();
                DB::table('membership_claims')->where('id', $claim->id)->update([
                    'token_hash' => null, 'completed_at' => now(), 'updated_at' => now(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Sign in if you already have an account or contact the administrator.']);
        } catch (ValidationException $exception) {
            if (! isset($exception->errors()['membership'])) {
                throw $exception;
            }
            throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Contact your association.']);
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
            && ! $owner->activation_rejected_at && Str::lower($owner->email) === $email;
    }

    private function unclaimedMatches(MembershipClaim $claim): Builder
    {
        Association::query()->whereNull('archived_at')->sharedLock()->findOrFail($claim->association_id);

        return $this->matchingMembers($claim->association_id, $claim->only(['first_name', 'middle_name', 'last_name']))->whereNull('user_id');
    }

    private function requireEligibleLink(Membership $member, ?string $userId, string $field, ?string $message = null): void
    {
        $this->eligibility->requireEligible(
            ['user_id' => $userId] + $member->getAttributes(),
            $member->joined_on->toDateString(), $member->ended_on?->toDateString(), $member->id,
            field: $field, privateMessage: $message,
        );
    }

    private function createAccount(string $email, Membership $member, string $password, string $channel): User
    {
        $owner = new User;
        $owner->forceFill([
            'first_name' => $member->first_name, 'middle_name' => $member->middle_name, 'last_name' => $member->last_name,
            'email' => $email, 'password' => $password,
            'email_verified_at' => $channel === 'email' ? now() : null,
            'role' => AccountRole::AssociationMember, 'status' => $channel === 'manual' ? AccountStatus::Invited : AccountStatus::Active,
        ])->save();

        return $owner;
    }
}
