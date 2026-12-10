<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks the session cookie "Secure" whenever the request arrived over HTTPS
 * (directly or through Cloudflare Tunnel). Plain http://localhost keeps working.
 * Runs before StartSession, so the cookie is issued with the right flag.
 */
class SecureCookiesOverHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isSecure()) {
            config(['session.secure' => true]);
        }

        return $next($request);
    }
}
