<?php

// Handles staff sign-in and sign-out.

namespace App\Http\Controllers;

use App\Jobs\SendAccountMail;
use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use LogicException;

class AdminSessionController extends Controller
{
    private const FAILURE_MESSAGE = 'Unable to sign in with those credentials.';

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, AuditRecorder $audit): RedirectResponse
    {
        $accountPortal = $request->routeIs('account.login.store');
        $loginRoute = $accountPortal ? 'account.login' : 'login';
        $credentials = $this->validateCredentials($request, $loginRoute);
        $credentials['is_active'] = true;
        $email = $credentials['email'];
        unset($credentials['email']);
        $credentials[] = fn (Builder $query) => $query->whereRaw('LOWER(email) = ?', [$email]);
        $guard = Auth::guard('web');
        if (! $guard instanceof SessionGuard) {
            throw new LogicException('The web guard must use the session driver.');
        }

        $signedIn = $guard->attemptWhen($credentials, fn (User $user) => in_array($user->staff_role, ['system_admin', 'field_officer'], true)
            || ($user->staff_role === null && $user->email_verified_at !== null));

        if (! $signedIn) {
            // An unsuccessful attempt cannot establish the identity of its actor.
            $audit->record('auth.login', 'failed');

            return redirect()->route($loginRoute)->withErrors([
                'email' => self::FAILURE_MESSAGE,
            ])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = $guard->user();
        try {
            $audit->record('auth.login', 'success', 'user', (string) $user->getAuthIdentifier());
        } catch (\Throwable $failure) {
            // A successful session must not survive if its mandatory audit entry failed.
            $guard->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $failure;
        }
        $time = now('Asia/Manila')->format('M j, Y g:i a T');
        SendAccountMail::deliver($user->email, 'New sign-in to your AssocMap account',
            "Your account signed in on {$time}. If you do not recognize this sign-in, reset your password and contact your AssocMap administrator.");

        return redirect()->route(match ($user->staff_role) {
            'system_admin' => 'admin',
            'field_officer' => 'field-officer.index',
            default => 'member.index',
        });
    }

    public function destroy(Request $request, AuditRecorder $audit): RedirectResponse
    {
        $user = $request->user('web');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // Retain the server-authenticated actor after the session has ended.
        $audit->record('auth.logout', 'success', 'user', (string) $user->getAuthIdentifier(), authenticatedActor: $user);

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }

    private function validateCredentials(Request $request, string $loginRoute): array
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        try {
            return $request->validate([
                'email' => ['bail', 'required', 'string', 'email:rfc', 'max:255'],
                'password' => ['required', 'string', 'max:4096'],
            ]);
        } catch (ValidationException $exception) {
            if (! $request->expectsJson()) {
                $exception->validator->errors()->add('login', self::FAILURE_MESSAGE);
            }

            throw $exception->redirectTo(route($loginRoute));
        }
    }
}
