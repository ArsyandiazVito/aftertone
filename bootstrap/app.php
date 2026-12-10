<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\EnsureVerifiedIfRequired;
use App\Http\Middleware\SecureCookiesOverHttps;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'active' => EnsureNotSuspended::class,
            'verified.optional' => EnsureVerifiedIfRequired::class,
        ]);
        // Cloudflare Tunnel (cloudflared) connects from this machine: trust its X-Forwarded-* headers
        // so HTTPS, the visitor IP (rate limits) and the public host are detected correctly.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->web(prepend: [SecureCookiesOverHttps::class], append: [SecurityHeaders::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
