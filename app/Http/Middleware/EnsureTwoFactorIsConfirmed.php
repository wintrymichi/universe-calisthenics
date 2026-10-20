<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * La 2FA è obbligatoria per gli amministratori: senza, vedono solo la pagina per attivarla.
 */
class EnsureTwoFactorIsConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isAdmin() && ! $user->hasConfirmedTwoFactor()) {
            return redirect()->route('two-factor.setup');
        }

        return $next($request);
    }
}
