<?php

namespace App\Http\Controllers;

use App\Http\Requests\AcceptStaffInvitationRequest;
use App\Http\Requests\InviteStaffRequest;
use App\Models\AccountRole;
use App\Services\FieldOfficerInvitations;
use App\Services\FieldOfficerInvitationToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FieldOfficerInvitationController extends Controller
{
    public function index(Request $request, FieldOfficerInvitations $invitations): View
    {
        $state = $request->query('state');
        $records = match ($state) {
            'pending' => $invitations->pending()->where('expires_at', '>', now()->toIso8601String()),
            'expired' => $invitations->pending()->where('expires_at', '<=', now()->toIso8601String()),
            'accepted' => $invitations->records()->whereNotNull('accepted_at'),
            'revoked' => $invitations->records()->whereNotNull('revoked_at'),
            default => $invitations->records(),
        };

        return view('admin.field-officer-invitations', ['state' => $state, 'invitations' => $records
            ->select('id', 'email', 'expires_at', 'accepted_at', 'revoked_at')->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    public function store(InviteStaffRequest $request, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $role = AccountRole::from($request->validated('role', AccountRole::FieldOfficer->value));
        $invitations->invite($request->user('web'), Str::lower(trim($request->validated('email'))), $role);

        return redirect()->route('admin.invitations.index')->with('status', 'Invitation created.');
    }

    public function resend(Request $request, string $invitation, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $invitations->resend($request->user('web'), $invitation);

        return redirect()->route('admin.invitations.index')->with('status', 'New invitation issued.');
    }

    public function revoke(Request $request, string $invitation, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $invitations->revoke($request->user('web'), $invitation);

        return redirect()->route('admin.invitations.index')->with('status', 'Invitation revoked.');
    }

    public function show(Request $request, string $token, FieldOfficerInvitations $invitations): Response
    {
        $email = $invitations->valid(new FieldOfficerInvitationToken($token))->firstOrFail()->email;

        return response()->view('auth.accept-invitation', ['email' => $email, 'acceptanceUrl' => $request->fullUrl()])
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(AcceptStaffInvitationRequest $request, string $token, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $invitations->accept(new FieldOfficerInvitationToken($token), $request->validated());

        return redirect()->route('account.login')->with('status', 'Invitation accepted. You can now sign in.');
    }
}
