<?php

namespace App\Http\Controllers;

use App\Services\AccountPasswords;
use App\Services\FieldOfficerInvitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FieldOfficerInvitationController extends Controller
{
    public function index(FieldOfficerInvitations $invitations): View
    {
        return view('admin.field-officer-invitations', ['invitations' => $invitations->pending()
            ->select('id', 'email', 'expires_at')->orderByDesc('id')->paginate(25)]);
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

    public function show(string $token, FieldOfficerInvitations $invitations): Response
    {
        $email = $invitations->valid($token)->firstOrFail()->email;

        return response()->view('auth.accept-invitation', compact('token', 'email'))->header('Referrer-Policy', 'no-referrer');
    }

    public function accept(Request $request, string $token, FieldOfficerInvitations $invitations): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'password' => AccountPasswords::rules(),
        ]);
        $invitations->accept(['token' => $token, 'account' => $data]);

        return redirect()->route('account.login')->with('status', 'Invitation accepted. You can now sign in.');
    }
}
