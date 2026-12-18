<?php

use App\Http\Middleware\DemoMode;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'active' => EnsureUserIsActive::class,
            'role' => EnsureRole::class,
        ]);

        // AuthenticateSession: a session (or a «remember me» cookie) made with an old password is logged out,
        // so changing the password ends the other sessions of the person (see User::changePassword).
        // DemoMode does nothing unless MIZAREL_DEMO is on; it decides who the visitor is before the routes ask.
        $middleware->web(append: [DemoMode::class, AuthenticateSession::class, EnsureUserIsActive::class, SetLocale::class, HandleInertiaRequests::class]);

        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: DemoMode::class);

        // On every answer, also when no nginx sits in front (Docker, artisan serve).
        $middleware->append(SecurityHeaders::class);

        // Behind the nginx of the server, which terminates HTTPS. Behind another reverse proxy
        // (Docker, a load balancer) list its addresses in TRUSTED_PROXIES, comma separated, or '*'.
        $proxies = env('TRUSTED_PROXIES');
        $middleware->trustProxies(at: match (true) {
            $proxies === '*' => '*',
            filled($proxies) => array_map('trim', explode(',', $proxies)),
            default => ['127.0.0.1', '::1'],
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The MCP endpoint answers in JSON (401 without a key), never with a redirect to the login page.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('mcp', 'mcp/*') || $request->expectsJson(),
        );
    })->create();
