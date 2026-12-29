<?php

namespace App\Http\Controllers;

use App\Http\Requests\WorkspaceLoginRequest;
use App\Jobs\SendAccountMail;
use App\Models\AccountRole;
use App\Models\AccountStatus;
use App\Models\User;
use App\Services\AuditRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class AdminSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(WorkspaceLoginRequest $request): Response
    {
        $guard = Auth::guard('web');
        $credentials = [
            'password' => $request->validated('password'),
            fn (Builder $query) => $query->useWritePdo()->whereRaw('LOWER(email) = ?', [$request->validated('email')]),
        ];
        if (! $guard->attemptWhen($credentials, fn (User $user) => $user->status === AccountStatus::Active
            && ! $user->membershipAccessIsRevoked()
            && ($user->role !== AccountRole::AssociationMember || $user->hasVerifiedAssociationIdentity()))) {
            return $request->failureResponse();
        }

        $request->session()->regenerate();
        $user = $guard->user();
        $time = now('Asia/Manila')->format('M j, Y g:i a T');
        SendAccountMail::deliver($user->email, 'New sign-in to your AssocMap account',
            "Your account signed in on {$time}. If you do not recognize this sign-in, reset your password and contact your AssocMap administrator.");

        if ($user->role === AccountRole::AssociationMember && $request->validated('link_membership')) {
            return redirect()->route('account.signup');
        }

        return redirect($user->role->home());
    }

    public function destroy(Request $request): RedirectResponse
    {
        $actor = $request->user('web');
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        try {
            app(AuditRecorder::class)->record('auth.logout', actor: $actor);
        } catch (\Throwable) {
            Log::critical('Sign-out completed but access history could not be recorded.');
        }

        return redirect()->route('login')->with('status', 'You have been signed out.');
    }
}
