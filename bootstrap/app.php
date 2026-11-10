<?php

use App\Http\Middleware\EnsurePasswordIsChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTwoFactorIsConfirmed;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\IdleTimeout;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\StartSession;
use App\Http\Middleware\StripRememberMe;
use App\Http\Middleware\VerifyCsrfToken;
use App\Http\Responses\LoginResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // L'ordine conta: il sito pubblico ha una rotta "/{pagina}" che va registrata per ultima.
        web: [
            __DIR__.'/../routes/auth.php',
            __DIR__.'/../routes/admin.php',
            __DIR__.'/../routes/client.php',
            __DIR__.'/../routes/public.php',
        ],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);

        $middleware->web(
            append: [EnsureUserIsActive::class, IdleTimeout::class],
            replace: [
                PreventRequestForgery::class => VerifyCsrfToken::class,
                BaseStartSession::class => StartSession::class,
            ],
        );

        $middleware->alias([
            'role' => EnsureRole::class,
            'password.changed' => EnsurePasswordIsChanged::class,
            'two-factor.required' => EnsureTwoFactorIsConfirmed::class,
            'no-store' => NoStore::class,
            'no-remember' => StripRememberMe::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn (Request $request) => LoginResponse::homeFor($request->user()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Questi campi non tornano mai nel modulo dopo un errore e non finiscono nella sessione.
        $exceptions->dontFlash([
            'current_password',
            'password',
            'password_confirmation',
            'code',
            'recovery_code',
        ]);
    })->create();
