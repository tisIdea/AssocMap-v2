<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;

class FieldOfficerInvitations
{
    public function __construct(private AccountAudit $audit) {}

    public function invite(User $actor, string $email, AccountRole $role = AccountRole::FieldOfficer): void
    {
        abort_unless(in_array($role, [AccountRole::Admin, AccountRole::FieldOfficer], true), 422);
        try {
            DB::transaction(function () use ($actor, $email, $role): void {
                $this->lockAdministrator($actor);
                $invitation = $this->records()->where('email', $email)->lockForUpdate()->first();
                $user = $this->invitedAccount($email, $invitation);
                if ($user !== null && $user->role !== $role) {
                    throw ValidationException::withMessages(['email' => 'An invitation already reserves this email for another staff role.']);
                }
                $this->issue($user ?? $this->reserve($email, $role), $actor);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }

    public function resend(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lockAdministrator($actor);
            $invitation = $this->pending()->where('id', $id)->lockForUpdate()->firstOrFail();
            $user = $this->invitedAccount($invitation->email, $invitation);
            $this->issue($user ?? $this->reserve($invitation->email, AccountRole::FieldOfficer), $actor);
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
        return $this->records()->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public function records(): Builder
    {
        return DB::table('field_officer_invitations');
    }

    public function valid(FieldOfficerInvitationToken $token): Builder
    {
        return $this->pending()->where('token_hash', $token->hash())->where('expires_at', '>', now()->toIso8601String());
    }

    /** @param array{first_name: string, last_name: string, password: string} $account */
    public function accept(FieldOfficerInvitationToken $token, array $account): void
    {
        try {
            DB::transaction(function () use ($token, $account): void {
                $invitation = $this->valid($token)->lockForUpdate()->firstOrFail();
                // Old signed links can still be accepted during their original validity period.
                $user = $this->invitedAccount($invitation->email, $invitation)
                    ?? $this->reserve($invitation->email, AccountRole::FieldOfficer);
                $user->fill($account)->forceFill(['status' => AccountStatus::Active, 'email_verified_at' => now()])->save();
                DB::table('field_officer_invitations')->where('id', $invitation->id)->update([
                    'user_id' => $user->id, 'accepted_at' => now(), 'token_hash' => null, 'updated_at' => now(),
                ]);
                $this->audit->record('invitation_accepted', $user->id);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }

    private function issue(User $user, User $actor): void
    {
        $token = FieldOfficerInvitationToken::issue();
        $expiresAt = now()->addHours(48);
        $link = $this->acceptanceLink($token, $expiresAt);

        DB::table('field_officer_invitations')->upsert([[
            'id' => (string) Str::uuid7(),
            'email' => $user->email, 'user_id' => $user->id, 'invited_by' => $actor->id,
            'token_hash' => $token->hash(),
            'expires_at' => $expiresAt->toIso8601String(), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['email'], ['user_id', 'token_hash', 'invited_by', 'expires_at', 'revoked_at', 'updated_at']);

        $staffTitle = $user->role === AccountRole::Admin ? 'Administrator' : 'Field Officer';
        SendAccountMail::deliverMessage($user->email, new AccountMessage(
            "AssocMap {$staffTitle} invitation",
            'Accept your invitation and set a password within 48 hours.',
            $link,
            buttonLabel: 'Accept invitation',
        ));
    }

    private function acceptanceLink(FieldOfficerInvitationToken $token, DateTimeInterface $expiresAt): string
    {
        $origin = (string) config('app.url');
        if (! $this->acceptsOrigin($origin)) {
            throw ValidationException::withMessages(['email' => 'Invitation links are unavailable. Ask the deployment administrator to check the application URL.']);
        }

        $urls = new UrlGenerator(app('router')->getRoutes(), Request::create($origin));
        $urls->useOrigin($origin);
        $urls->setKeyResolver(fn () => config('app.key'));

        return $urls->temporarySignedRoute('account.invitation.show', $expiresAt, $token->routeParameters());
    }

    private function acceptsOrigin(string $origin): bool
    {
        if (! filter_var($origin, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($origin) ?: [];
        $schemes = app()->isProduction() ? ['https'] : ['http', 'https'];
        $forbidden = array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts));

        return in_array($parts['scheme'] ?? null, $schemes, true) && $forbidden === [];
    }

    private function lockAdministrator(User $actor): void
    {
        $admin = User::query()->sharedLock()->find($actor->id);
        abort_unless($admin?->status === AccountStatus::Active && $admin->role === AccountRole::Admin, 403);
    }

    private function invitedAccount(string $email, ?stdClass $invitation): ?User
    {
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();
        if (isset($invitation->accepted_at) || ($user !== null && ($user->id !== ($invitation->user_id ?? null)
            || $user->status !== AccountStatus::Invited || $user->role === AccountRole::AssociationMember))) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }

        abort_if($user === null && isset($invitation->user_id), 404);

        return $user;
    }

    private function reserve(string $email, AccountRole $role): User
    {
        $user = new User;
        $user->forceFill([
            'email' => $email, 'first_name' => '', 'last_name' => '', 'password' => Str::random(64),
            'role' => $role, 'status' => AccountStatus::Invited,
        ])->save();

        return $user;
    }
}
