<?php

// Restricts protected pages to active system administrators.

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSystemAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('web');
        if ($user !== null && $user === $request->attributes->get(DevelopmentPreview::class)) {
            return $next($request);
        }

        $currentUser = $user?->newQuery()->useWritePdo()->find($user->getAuthIdentifier());

        if (! $this->isActiveSystemAdministrator($currentUser)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(403, 'System Administrator access is required.');
        }

        return $next($request);
    }

    private function isActiveSystemAdministrator(?Model $currentUser): bool
    {
        if ($currentUser === null) {
            return false;
        }

        if (! $currentUser->is_active) {
            return false;
        }

        return $currentUser->staff_role === 'system_admin';
    }
}
