<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AuditLogger::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        $audit = fn () => $this->app->make(AuditLogger::class);

        Event::listen(Login::class, function (Login $event) use ($audit) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            $audit()->log('login.success', $event->user, null, $event->user);
        });

        // Le credenziali dell'evento contengono anche la password: si usa solo l'email per trovare l'account.
        Event::listen(Failed::class, function (Failed $event) use ($audit) {
            $email = Str::lower(trim((string) ($event->credentials['email'] ?? '')));
            $user = $event->user ?? ($email !== '' ? User::where('email', $email)->first() : null);
            $audit()->log('login.failed', $user, null, null);
        });

        Event::listen(Logout::class, function (Logout $event) use ($audit) {
            if ($event->user) {
                $audit()->log('logout', $event->user, null, $event->user);
            }
        });

        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($event) => $audit()->log('2fa.enabled', $event->user, null, $event->user));
        Event::listen(TwoFactorAuthenticationFailed::class, fn ($event) => $audit()->log('2fa.failed', $event->user, null, null));
        Event::listen(RecoveryCodeReplaced::class, fn ($event) => $audit()->log('2fa.recovery_used', $event->user, null, $event->user));
    }
}
