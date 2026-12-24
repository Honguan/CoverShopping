<?php

use App\Http\Controllers\ReadinessController;
use App\Http\Middleware\BlockInGuestModeMiddleware;
use App\Http\Middleware\EnsureActiveUserMiddleware;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SetLocaleMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/health/live',
        then: function (): void {
            Route::get('/health/ready', ReadinessController::class)->name('health.ready');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $trustedProxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES')))));
        if ($trustedProxies !== []) {
            // Only the client address and scheme come from the proxy; host, port and prefix headers can be set by visitors.
            $middleware->trustProxies(at: $trustedProxies, headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        }

        $middleware->web(append: [
            SetLocaleMiddleware::class,
            AuthenticateSession::class,
            EnsureActiveUserMiddleware::class,
            SecurityHeadersMiddleware::class,
        ]);

        // Gateway callbacks are authenticated by their signatures instead of a session token.
        $middleware->validateCsrfTokens(except: ['payments/stripe/webhook', 'payments/ecpay/notify']);

        $middleware->alias([
            'closed-in-guest-mode' => BlockInGuestModeMiddleware::class,
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })
    ->create();
