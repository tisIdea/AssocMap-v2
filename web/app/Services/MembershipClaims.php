<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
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
            return;
        }

        $associationId = (int) $details['association_id'];
        $name = $details['full_name'];
        $members = $this->matchingMembers($associationId, $name)->limit(2)->get();
        if ($members->isEmpty()) {
            return;
        }

        $member = $members->first();
        $reason = match (true) {
            $members->count() > 1 => 'Ambiguous roster name',
            ! $member->contact_email => 'Roster email missing',
            Str::lower(trim($member->contact_email)) !== $email => 'Roster email differs',
            default => 'Confirm roster email',
        };

        DB::table('membership_claims')->insertOrIgnore([
            'association_id' => $associationId, 'full_name' => $name, 'email' => $email,
            'requested_by' => $actor?->id, 'review_reason' => $reason,
            'created_at' => now(), 'updated_at' => now(),
        ]);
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
            SendAccountMail::deliver($email, 'Verify your AssocMap membership claim', 'Confirm your membership claim within 24 hours using this link.',
                SendAccountMail::linkTo('account.claim.confirm', ['token' => $token]));
        }, 3);
    }

    public function valid(string $token): \Illuminate\Database\Query\Builder
    {
        return DB::table('membership_claims')->whereNotNull('approved_by')->whereNull('completed_at')
            ->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now());
    }

    public function complete(string $token, ?User $actor, ?string $password): void
    {
        try {
            DB::transaction(function () use ($token, $actor, $password): void {
                $owner = $actor ? User::query()->lockForUpdate()->find($actor->id) : null;
                $claim = $this->valid($token)->lockForUpdate()->firstOrFail();
                $this->authorizeCompletion($claim, $actor, $owner);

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
