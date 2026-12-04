<?php

namespace App\Providers;

use App\Content\ContentRepository;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Analytics;
use App\Support\HtmlSanitizer;
use App\Support\HttpLan;
use App\Support\LoginThrottle;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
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
        $this->app->singleton(HtmlSanitizer::class);
        $this->app->scoped(ContentRepository::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceHttps();
        }

        // Solo per prove in rete locale, mai in produzione (vedi HttpLan).
        if (HttpLan::enabled()) {
            config(['session.secure' => false]);
        }

        Paginator::defaultView('partials.pagination');
        Paginator::defaultSimpleView('partials.pagination');

        // Negli indirizzi del pannello {client} è sempre un cliente e {admin} sempre un amministratore.
        Route::bind('client', fn (string $value) => User::clients()->whereKey($value)->firstOrFail());
        Route::bind('admin', fn (string $value) => User::admins()->whereKey($value)->firstOrFail());

        View::composer(['layouts.site', 'layouts.client', 'layouts.auth'], function ($view) {
            $content = $this->app->make(ContentRepository::class);
            $view->with('site', $content->settings());
        });
        View::composer('layouts.site', function ($view) {
            $content = $this->app->make(ContentRepository::class);
            $previewing = $content->previewing();
            $analyticsId = Analytics::id($content->settings());

            // Niente statistiche in anteprima e per gli amministratori: le loro visite non contano.
            if ($previewing || auth()->user()?->isAdmin()) {
                $analyticsId = null;
            }
            if ($analyticsId !== null) {
                Analytics::markUsed(request());
            }

            $view->with('menu', $content->menu())->with('previewing', $previewing)->with('analyticsId', $analyticsId);
        });

        $audit = fn () => $this->app->make(AuditLogger::class);

        Event::listen(Login::class, function (Login $event) use ($audit) {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            $audit()->log('login.success', $event->user, null, $event->user);
            LoginThrottle::trustDevice($event->user);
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
