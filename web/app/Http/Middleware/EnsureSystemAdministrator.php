<?php

// Restricts protected pages to active system administrators.

namespace App\Http\Middleware;

use App\Services\AuditRecorder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSystemAdministrator
{
    public function handle(Request $request, Closure $next): Response
    {
        // The local preview is for guests. Signed-in staff still need the administrator role.
        if (DevelopmentPreview::enabled($request) && $request->user('web')?->getAuthIdentifier() === null
            && ($request->isMethodSafe() || $request->routeIs('admin.associations.preview'))) {
            return $next($request);
        }
        $user = $request->user('web');
        $currentUser = $user?->newQuery()->useWritePdo()->find($user->getAuthIdentifier());

        if (! $this->isActiveSystemAdministrator($currentUser)) {
            app(AuditRecorder::class)->record('access.admin_denied', 'denied');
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
