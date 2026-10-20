<?php

namespace App\Http\Middleware;

use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scadenza per inattività: 30 minuti per gli amministratori (config session.admin_idle_minutes).
 * Per i clienti vale la durata della sessione (SESSION_LIFETIME), che in Laravel conta già dall'ultima attività.
 */
class IdleTimeout
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->isAdmin() && $request->hasSession()) {
            $last = $request->session()->get('last_activity_at');
            $limit = (int) config('session.admin_idle_minutes', 30) * 60;

            if ($last && now()->getTimestamp() - (int) $last > $limit) {
                $this->audit->log('session.expired', $user, null, $user);

                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', 'Sessione scaduta per inattività. Accedi di nuovo.');
            }

            $request->session()->put('last_activity_at', now()->getTimestamp());
        }

        return $next($request);
    }
}
