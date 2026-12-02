<?php

namespace App\Http\Controllers;

use App\Services\AccountPasswords;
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
            'pending' => $invitations->pending()->where('expires_at', '>', now()),
            'expired' => $invitations->pending()->where('expires_at', '<=', now()),
            'accepted' => $invitations->records()->whereNotNull('accepted_at'),
            'revoked' => $invitations->records()->whereNotNull('revoked_at'),
            default => $invitations->records(),
        };

        return view('admin.field-officer-invitations', ['state' => $state, 'invitations' => $records
            ->select('id', 'email', 'expires_at', 'accepted_at', 'revoked_at')->orderByDesc('id')->paginate(25)->withQueryString()]);
    }

    public function store(Request $request, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'string', 'email:rfc', 'max:255']]);
        $invitations->invite($request->user('web'), Str::lower(trim($data['email'])));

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

    public function accept(Request $request, string $token, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => AccountPasswords::rules(),
        ]);
        $invitations->accept(new FieldOfficerInvitationToken($token), $data);

        return redirect()->route('account.login')->with('status', 'Invitation accepted. You can now sign in.');
    }
}
