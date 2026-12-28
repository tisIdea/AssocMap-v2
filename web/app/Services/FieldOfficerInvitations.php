<?php

namespace App\Services;

use App\Jobs\SendAccountMail;
use App\Mail\AccountMessage;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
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
            // Reference the invitation by ID without copying its email or token into the log.
            $id = $this->records()->where('email', $email)->value('id');
            app(AuditRecorder::class)->record('account.invitation_issued', 'success', 'field_officer_invitation', (string) $id);
        }, 3);
    }

    public function resend(User $actor, string $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $this->lockAdministrator($actor);
            $invitation = $this->pending()->where('id', $id)->lockForUpdate()->firstOrFail();
            $this->rejectExistingAccount($invitation->email);
            $this->issue(['email' => $invitation->email, 'invited_by' => $actor->id]);
            app(AuditRecorder::class)->record('account.invitation_reissued', 'success', 'field_officer_invitation', $id);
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
            app(AuditRecorder::class)->record('account.invitation_revoked', 'success', 'field_officer_invitation', $id);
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
        return $this->pending()->where('token_hash', $token->hash())->where('expires_at', '>', now());
    }

    /** @param array{first_name: string, last_name: string, password: string} $account */
    public function accept(FieldOfficerInvitationToken $token, array $account): void
    {
        try {
            DB::transaction(function () use ($token, $account): void {
                $invitation = $this->valid($token)->lockForUpdate()->firstOrFail();
                $this->rejectExistingAccount($invitation->email);

                $user = new User;
                $user->fill(['email' => $invitation->email] + $account);
                $user->forceFill(['staff_role' => 'field_officer', 'is_active' => true, 'email_verified_at' => now()])->save();
                DB::table('field_officer_invitations')->where('id', $invitation->id)->update([
                    'accepted_at' => now(), 'token_hash' => null, 'updated_at' => now(),
                ]);
                app(AuditRecorder::class)->record('account.invitation_accepted', 'success', 'user', (string) $user->id);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }

    /** @param array{email: string, invited_by: int} $invitation */
    private function issue(array $invitation): void
    {
        $token = FieldOfficerInvitationToken::issue();
        $expiresAt = now()->addHours(48);
        $link = $this->acceptanceLink($token, $expiresAt);

        DB::table('field_officer_invitations')->upsert([$invitation + [
            'token_hash' => $token->hash(),
            'expires_at' => $expiresAt, 'revoked_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['email'], ['token_hash', 'invited_by', 'expires_at', 'revoked_at', 'updated_at']);

        SendAccountMail::deliverMessage($invitation['email'], new AccountMessage(
            'AssocMap Field Officer invitation',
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
        abort_unless($admin?->is_active && $admin->staff_role === 'system_admin', 403);
    }

    private function rejectExistingAccount(string $email): void
    {
        if (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => 'An account already uses this email address.']);
        }
    }
}
