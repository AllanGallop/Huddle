<?php

use App\Http\Middleware\EnsurePrivacyPolicyAccepted;
use App\Http\Middleware\EnsureUserCanAccessMentors;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Shared hosts terminate TLS at a proxy. Without this, secure
        // session / remember-me cookies are set incorrectly and logins look flaky.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'mentor' => EnsureUserCanAccessMentors::class,
            'privacy.accepted' => EnsurePrivacyPolicyAccepted::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/sumup',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
