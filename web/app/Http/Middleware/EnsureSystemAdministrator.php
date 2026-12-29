<?php

// Restricts protected pages to active system administrators.

namespace App\Http\Middleware;

use App\Services\AuditRecorder;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use PDOException;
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
            $request->attributes->set('admin_audit_denied', true);
            try {
                // Classify audit read denials specifically, once, before invalidating the session.
                $event = match (true) {
                    // The print route is an export, including when permission is denied.
                    $request->routeIs('admin.audit-logs.export', 'admin.audit-logs.export.print') => 'audit.exported',
                    $request->routeIs('admin.audit-logs.index', 'admin.audit-logs.show') => 'audit.viewed',
                    default => 'access.admin_denied',
                };
                app(AuditRecorder::class)->record($event, 'denied');
            } catch (PDOException) {
                // An audit outage must not prevent the unauthorized session from ending.
                Log::warning('Administrator access denial could not be stored in the audit log.');
            }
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
