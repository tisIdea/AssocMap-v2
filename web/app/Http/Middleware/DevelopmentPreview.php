<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\SessionGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DevelopmentPreview
{
    public static function available(Request $request): bool
    {
        return config('app.env') === 'local'
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true)
            && ! $request->headers->has('X-Forwarded-For');
    }

    public static function enabled(Request $request): bool
    {
        return self::available($request)
            && $request->session()->get('development_preview') === true;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::enabled($request)) {
            // Explicitly simulate writes, and allow the roster's session-only preview.
            if (! $request->isMethodSafe() && $request->routeIs('admin.associations.store', 'admin.associations.president.update')) {
                return redirect()->route('admin')->with('status', 'Test action completed. No changes were saved.');
            }
            abort_unless($request->isMethodSafe() || $request->routeIs('admin.associations.preview'), 403, 'Changes are unavailable in development preview.');
            if (! $request->routeIs('admin')) {
                return $next($request);
            }

            /** @var SessionGuard $guard */
            $guard = Auth::guard('web');
            if (! $guard->check()) {
                $preview = new User;
                $preview->forceFill(['first_name' => 'Administrator', 'staff_role' => 'system_admin', 'is_active' => true]);
                $request->attributes->set(self::class, $preview);
                $guard->setUser($preview);

                try {
                    return $next($request);
                } finally {
                    $guard->forgetUser();
                }
            }
        }

        return $next($request);
    }
}
