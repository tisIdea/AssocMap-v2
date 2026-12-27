<?php

namespace App\Http\Middleware;

use App\Models\AccountStatus;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $user = $guard->user();
        if ($user === null || $user === $request->attributes->get(DevelopmentPreview::class)) {
            return $next($request);
        }

        $current = User::query()->useWritePdo()->find($user->getAuthIdentifier());
        if ($current?->status !== AccountStatus::Active
            || $current->membershipAccessIsRevoked()
            || $current->access_version !== $request->session()->get('account_access_version')) {
            $guard->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403);
        }

        $guard->setUser($current);

        return $next($request);
    }
}
