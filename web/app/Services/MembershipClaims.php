<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\Association;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class MembershipClaims
{
    /** @param array{association_id: int|numeric-string, full_name: string, email: string} $details */
    public function submit(?User $actor, array $details): void
    {
        $email = Str::lower(trim($details['email']));
        if ($actor !== null && ! $this->ownsActiveMailbox($actor, $email)) {
            app(AuditRecorder::class)->record('membership.claim_requested', 'denied', authenticatedActor: $actor);
            return;
        }

        $associationId = (int) $details['association_id'];
        $name = $details['full_name'];
        DB::transaction(function () use ($associationId, $name, $email, $actor): void {
            $association = Association::query()->whereNull('archived_at')->lockForUpdate()->find($associationId);
            if (! $association) {
                app(AuditRecorder::class)->record('membership.claim_requested', 'failed', authenticatedActor: $actor);
                return;
            }

            // Never automatically link ambiguous names, claimed memberships, or a different mailbox.
            $members = $this->matchingMembers($associationId, $name)->lockForUpdate()->limit(2)->get();
            $member = $members->first();
            if ($members->count() !== 1 || $member->user_id !== null || ! $member->contact_email
                || Str::lower(trim($member->contact_email)) !== $email) {
                // Keep the public response generic and omit the submitted identity from the audit entry.
                app(AuditRecorder::class)->record('membership.claim_requested', 'failed', authenticatedActor: $actor);
                return;
            }

            DB::table('membership_claims')->insertOrIgnore([
                'association_id' => $associationId, 'full_name' => $name, 'email' => $email,
                'requested_by' => $actor?->id, 'review_reason' => 'Automatic roster match',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $claim = DB::table('membership_claims')->where('association_id', $associationId)
                ->where('email', $email)->lockForUpdate()->first();
            if (! $claim || $claim->completed_at || ($claim->requested_by && (int) $claim->requested_by !== $actor?->id)) {
                app(AuditRecorder::class)->record('membership.claim_requested', 'failed', authenticatedActor: $actor);
                return;
            }

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $claim->id)->update([
                'full_name' => $name, 'membership_id' => $member->id, 'requested_by' => $actor?->id,
                'approved_by' => null, 'review_reason' => 'Automatic roster match',
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'updated_at' => now(),
            ]);
            $this->sendVerificationEmail($email, $token);
            // Record issuance against the claim ID, never its mailbox or verification token.
            app(AuditRecorder::class)->record('membership.claim_requested', 'success', 'membership_claim', (string) $claim->id, authenticatedActor: $actor);
        }, 3);
    }

    public function matchingMembers(int $associationId, string $name): Builder
    {
        $normalized = Str::lower(Str::squish($name));

        return Membership::query()->where('association_id', $associationId)->currentOn(now('Asia/Manila')->toDateString())
            ->whereHas('association', fn (Builder $query) => $query->whereNull('archived_at'))
            ->where(function (Builder $query) use ($normalized): void {
                $query->whereRaw("LOWER(TRIM(first_name) || ' ' || TRIM(last_name)) = ?", [$normalized])
                    ->orWhereRaw("LOWER(TRIM(first_name) || ' ' || COALESCE(NULLIF(TRIM(middle_name), '') || ' ', '') || TRIM(last_name)) = ?", [$normalized]);
            });
    }

    /** @param array{membership_id: int|numeric-string, email: string} $approval */
    public function approve(User $actor, string $id, array $approval): void
    {
        $email = Str::lower(trim($approval['email']));
        DB::transaction(function () use ($actor, $id, $approval, $email): void {
            $admin = User::query()->sharedLock()->find($actor->id);
            abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
            $claim = DB::table('membership_claims')->whereNull('completed_at')->where('id', $id)->lockForUpdate()->firstOrFail();
            if ($claim->email !== $email) {
                throw ValidationException::withMessages(['email' => 'Confirm the mailbox submitted on this request.']);
            }
            $member = $this->unclaimedMatches($claim)->lockForUpdate()->find((int) $approval['membership_id']);
            if (! $member) {
                throw ValidationException::withMessages(['membership_id' => 'Select a current, unclaimed matching roster entry.']);
            }

            $token = bin2hex(random_bytes(32));
            DB::table('membership_claims')->where('id', $id)->update([
                'membership_id' => $member->id, 'approved_by' => $admin->id,
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'updated_at' => now(),
            ]);
            $this->sendVerificationEmail($email, $token);
            app(AuditRecorder::class)->record('membership.claim_approved', 'success', 'membership_claim', $id, authenticatedActor: $admin);
        }, 3);
    }

    private function sendVerificationEmail(string $email, string $token): void
    {
        SendAccountMail::deliverMessage($email, new AccountMessage(
            'Verify your AssocMap membership claim',
            'Continue to set a password or link your existing AssocMap account. This link expires in 24 hours and can be used once. If you did not request this claim, you can ignore this email.',
            SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]),
            'Verify email and continue',
        ));
    }

    public function valid(string $token): \Illuminate\Database\Query\Builder
    {
        return DB::table('membership_claims')->where(fn ($query) => $query->whereNotNull('approved_by')
            ->orWhere('review_reason', 'Automatic roster match'))->whereNotNull('membership_id')->whereNull('completed_at')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now());
    }

    public function complete(string $token, ?User $actor, ?string $password): void
    {
        try {
            DB::transaction(function () use ($token, $actor, $password): void {
                $owner = $actor ? User::query()->lockForUpdate()->find($actor->id) : null;
                $claim = $this->valid($token)->lockForUpdate()->firstOrFail();
                $this->authorizeCompletion($claim, $actor, $owner);

                if ($claim->review_reason === 'Automatic roster match') {
                    $matches = $this->matchingMembers($claim->association_id, $claim->full_name)->lockForUpdate()->limit(2)->get();
                    $match = $matches->first();
                    if ($matches->count() !== 1 || (int) $match->id !== (int) $claim->membership_id
                        || ! $match->contact_email || Str::lower(trim($match->contact_email)) !== $claim->email) {
                        throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Contact your association.']);
                    }
                }

                $eligible = $this->unclaimedMatches($claim);
                $this->lockRegistryMatches($eligible->findOrFail($claim->membership_id), $owner);
                $member = $eligible->lockForUpdate()->findOrFail($claim->membership_id);

                if (! $owner) {
                    $owner = $this->createAccount($claim->email, $member, $password);
                } else {
                    $owner->forceFill(['email_verified_at' => $owner->email_verified_at ?? now()])->save();
                }

                $member->user_id = $owner->id;
                $member->save();
                DB::table('membership_claims')->where('id', $claim->id)->update([
                    'token_hash' => null, 'completed_at' => now(), 'updated_at' => now(),
                ]);
                app(AuditRecorder::class)->record('membership.claim_completed', 'success', 'membership_claim', (string) $claim->id, authenticatedActor: $owner);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['claim' => 'This claim could not be linked. Sign in if you already have an account or contact the administrator.']);
        }
    }

    private function authorizeCompletion(stdClass $claim, ?User $actor, ?User $owner): void
    {
        $hasRequester = $actor !== null || $claim->requested_by;
        $requiresOwner = $hasRequester || User::query()->whereRaw('LOWER(email) = ?', [$claim->email])->exists();
        if (! $requiresOwner) {
            return;
        }

        $matchesRequester = ! $claim->requested_by || (int) $claim->requested_by === $owner?->id;
        abort_unless($matchesRequester && $this->ownsActiveMailbox($owner, $claim->email), 403);
    }

    private function ownsActiveMailbox(?User $owner, string $email): bool
    {
        return $owner?->is_active && Str::lower($owner->email) === $email;
    }

    private function unclaimedMatches(stdClass $claim): Builder
    {
        Association::query()->whereNull('archived_at')->sharedLock()->findOrFail($claim->association_id);

        return $this->matchingMembers($claim->association_id, $claim->full_name)->whereNull('user_id');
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

        if ($owners->contains(fn ($id) => $id !== null && (int) $id !== $owner?->id)) {
            throw ValidationException::withMessages(['claim' => 'This roster identity is linked to an existing account. Contact the administrator to claim it with that account.']);
        }
    }

    private function createAccount(string $email, Membership $member, ?string $password): User
    {
        $owner = new User;
        $owner->forceFill([
            'first_name' => $member->first_name, 'middle_name' => $member->middle_name, 'last_name' => $member->last_name,
            'email' => $email, 'password' => $password, 'email_verified_at' => now(), 'is_active' => true,
        ])->save();

        return $owner;
    }
}
