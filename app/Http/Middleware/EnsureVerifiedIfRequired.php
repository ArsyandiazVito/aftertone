<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVerifiedIfRequired
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && config('aftertone.require_email_verification') && ! $user->hasVerifiedEmail() && ! $user->isAdmin()) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Please verify your email address.'], 409)
                : redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
