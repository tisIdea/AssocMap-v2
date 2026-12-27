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

    public function revoke(User $actor, string $id, ?string $email, string $reason, int $revision): void
    {
        try {
            DB::transaction(function () use ($actor, $id, $email, $reason, $revision) {
                $this->lockAdministrator($actor);
                $invite = $this->pending()->where('id', $id)->lockForUpdate()->firstOrFail();
                abort_if($revision !== $invite->revision, 409);
                $user = $this->invitedAccount($invite->email, $invite);
                if ($email && (! $user || $email === $invite->email || $this->records()->where('email', $email)->exists() ||
                    User::query()->whereRaw('lower(email)=?', [$email])->exists())) {
                    throw ValidationException::withMessages(['email' => 'Choose an unused replacement address.']);
                }
                $this->records()->where('id', $id)->update(['revoked_at' => now(), 'token_hash' => null,
                    'email' => $id.'@revoked.invalid', 'user_id' => $email ? null : $user?->id, 'updated_at' => now()]);
                AccountAudit::lifecycle($email ? 'invitation_corrected' : 'invitation_cancelled', $actor->id, $user?->id, reason: $reason,
                    changes: ['invitation_id' => $id, 'previous' => AccountAudit::maskEmail($invite->email), 'replacement' => AccountAudit::maskEmail($email)]);
                if ($user) {
                    $user->forceFill(['email' => $email ?? $user->id.'@revoked.invalid', 'status' => $email ? AccountStatus::Invited : AccountStatus::Suspended,
                        'password' => Str::random(64), 'access_version' => (string) Str::uuid(), 'remember_token' => Str::random(60)])->save();
                    if ($email) {
                        $this->issue($user, $actor);
                    }
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Choose an unused replacement address.']);
        }
    }

    public function pending(): Builder
    {
        return $this->records()->whereNull('accepted_at')->whereNull('revoked_at');
    }

    public function records(): Builder
    {
        return DB::table('field_officer_invitations');
    }

    public function withStaffRole(Builder $records): Builder
    {
        return $records->addSelect(['staff_role' => User::query()->select('role')
            ->whereColumn('users.id', 'field_officer_invitations.user_id')]);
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
                AccountAudit::lifecycle('invitation_accepted', $user->id, $user->id, changes: ['invitation_id' => $invitation->id]);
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

        $existing = $this->records()->where('email', $user->email)->lockForUpdate()->first();
        DB::table('field_officer_invitations')->upsert([[
            'id' => (string) Str::uuid7(), 'revision' => ($existing->revision ?? -1) + 1,
            'email' => $user->email, 'user_id' => $user->id, 'invited_by' => $actor->id,
            'token_hash' => $token->hash(),
            'expires_at' => $expiresAt->toIso8601String(), 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['email'], ['revision', 'user_id', 'token_hash', 'invited_by', 'expires_at', 'revoked_at', 'updated_at']);

        AccountAudit::lifecycle($existing ? 'invitation_reissued' : 'invitation_issued', $actor->id, $user->id, changes: ['role' => $user->role->value,
            'invitation_id' => $this->records()->where('email', $user->email)->value('id')]);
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
        abort_unless($admin?->status === AccountStatus::Active && $admin->role === AccountRole::Admin
            && $admin->access_version === $actor->access_version, 403);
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
