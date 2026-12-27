<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasswordRecoveryRequest;
use App\Services\AccountEmailChanges;
use App\Services\AccountPasswords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AccountSecurityController extends Controller
{
    public function forgot(): View
    {
        return view('auth.forgot-password');
    }

    public function requestReset(PasswordRecoveryRequest $request, AccountPasswords $passwords): RedirectResponse
    {
        $passwords->requestReset(Str::lower(trim($request->validated('email'))));

        return redirect()->route('account.password.forgot')->with('status', 'If an eligible account exists, a password reset email will be sent.');
    }

    public function resetForm(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return response()->view('auth.reset-password', ['token' => $token, 'email' => is_string($email) ? $email : ''])
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function reset(PasswordRecoveryRequest $request, string $token, AccountPasswords $passwords): RedirectResponse
    {
        $data = $request->validated();
        $data['email'] = Str::lower(trim($data['email']));
        if (! $passwords->reset($data + ['token' => $token])) {
            return redirect()->route('account.password.forgot')->withErrors(['email' => 'This password reset link is no longer valid.']);
        }

        return redirect()->route('account.login')->with('status', 'Password reset. You can now sign in.');
    }

    public function edit(Request $request): View
    {
        $user = $request->user('web');
        abort_unless($user->is_active, 403);

        return view('auth.account-security', compact('user'));
    }

    public function changePassword(Request $request, AccountPasswords $passwords): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'], 'password' => AccountPasswords::rules(),
        ]);
        $version = $passwords->change($request->user('web'), $data['current_password'], $data['password']);
        $request->session()->regenerate(true);
        $request->session()->put('account_access_version', $version);

        return redirect()->route('account.security')->with('status', 'Password changed.');
    }

    public function sendVerification(Request $request, AccountEmailChanges $changes): RedirectResponse
    {
        $changes->sendVerification($request->user('web'));

        return redirect()->route('account.security')->with('status', 'Check your sign-in email for a verification link. It expires in one hour.');
    }

    public function showVerification(Request $request, string $proof, AccountEmailChanges $changes): Response
    {
        $user = $request->user('web');
        abort_unless($user->email_verified_at === null && hash_equals($changes->mailboxProof($user), $proof), 403);

        return response()->view('auth.verify-mailbox', ['confirmationUrl' => $request->fullUrl()])
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function verifyMailbox(Request $request, string $proof, AccountEmailChanges $changes): RedirectResponse
    {
        $changes->verifyMailbox($request->user('web'), $proof);

        return redirect()->route('account.security')->with('status', 'Email verified. You can now use it to reset your password.');
    }

    public function requestEmailChange(Request $request, AccountEmailChanges $changes): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:4096'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ]);
        $changes->request($request->user('web'), Str::lower(trim($data['email'])), $data['current_password']);

        return redirect()->route('account.security')->with('status', 'Confirm the change from both mailboxes within 24 hours.');
    }

    public function showEmailConfirmation(string $side, string $token, AccountEmailChanges $changes): Response
    {
        $changes->valid($side, $token)->firstOrFail();

        return response()->view('auth.confirm-email-change', compact('side', 'token'))->header('Referrer-Policy', 'no-referrer');
    }

    public function confirmEmail(Request $request, string $side, string $token, AccountEmailChanges $changes): RedirectResponse
    {
        $completed = $changes->confirm($side, $token);
        if ($completed && $completed->is($request->user('web'))) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route($request->user('web') ? 'account.security' : 'login')
            ->with('status', $completed ? 'Email updated.' : 'Mailbox confirmed. The other mailbox must also confirm.');
    }
}
