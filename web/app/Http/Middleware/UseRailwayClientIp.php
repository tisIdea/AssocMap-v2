<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseRailwayClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('trustedproxy.railway') && $request->isFromTrustedProxy()) {
            $clientIp = $request->headers->get('X-Real-IP');
            $request->headers->remove('X-Forwarded-For');
            if (filter_var($clientIp, FILTER_VALIDATE_IP)) {
                $request->headers->set('X-Forwarded-For', $clientIp);
            }
        }

        return $next($request);
    }
}
