<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Responses\FailedPasswordResetResponse;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\PasswordResetResponse;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\ClientNetwork;
use App\Support\LoginThrottle;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse as FailedPasswordResetResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use RuntimeException;

class FortifyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Le rotte con gli indirizzi in italiano sono in routes/auth.php.
        Fortify::ignoreRoutes();

        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->bind(PasswordResetResponseContract::class, PasswordResetResponse::class);
        $this->app->bind(FailedPasswordResetResponseContract::class, FailedPasswordResetResponse::class);
    }

    public function boot(): void
    {
        Fortify::loginView(fn () => view('auth.login'));
        Fortify::resetPasswordView(fn (Request $request) => view('auth.reset-password', ['request' => $request]));
        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));
        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        Fortify::authenticateUsing(function (Request $request) {
            $email = Str::lower(trim((string) $request->input('email')));
            $password = (string) $request->input('password');

            $user = User::findByEmail($email);

            // Una verifica dell'hash avviene sempre, anche se l'account non esiste,
            // così il tempo di risposta non rivela quali email sono registrate.
            $dummy = Cache::rememberForever('auth.dummy-hash:'.config('hashing.driver'), fn () => Hash::make(Str::random(40)));

            try {
                $valid = Hash::check($password, $user?->password ?? $dummy);
            } catch (RuntimeException) {
                // Hash creato con un altro algoritmo e HASH_VERIFY attivo (vedi config/hashing.php):
                // l'accesso fallisce come una password errata, senza errore 500.
                Hash::check($password, $dummy);
                Log::warning('Accesso rifiutato: la password dell\'account usa un algoritmo diverso da quello configurato.');
                $valid = false;
            }

            if (! $user || ! $valid || ! $user->is_active || $user->temporaryPasswordExpired()) {
                return null;
            }

            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => $password])->save();
            }

            return $user;
        });

        // Tentativi di login: vedi LoginThrottle (limiti per account, IP e browser già usato per accedere).
        RateLimiter::for(LoginThrottle::LIMITER, function (Request $request) {
            $tooMany = function (Request $request, array $headers) {
                app(AuditLogger::class)->log('login.throttled', null, null, null);

                $minutes = max(1, (int) ceil(($headers['Retry-After'] ?? 60) / 60));

                return back()->withInput($request->only('email'))->withErrors([
                    'email' => "Troppi tentativi. Riprova tra {$minutes} minuti.",
                ]);
            };

            return LoginThrottle::limits($request, $tooMany);
        });

        // Codici 2FA: per account e IP, e per account da qualunque IP.
        RateLimiter::for('two-factor', function (Request $request) {
            $userId = (string) $request->session()->get('login.id');
            $tooMany = fn () => redirect()->route('login')->withErrors([
                'email' => 'Troppi codici errati. Accedi di nuovo tra qualche minuto.',
            ]);

            return [
                Limit::perMinute(5)->by('two-factor:'.$userId.'|'.ClientNetwork::key($request->ip()))->response($tooMany),
                Limit::perHour(20)->by('two-factor:user:'.$userId)->response($tooMany),
            ];
        });

        // Richieste di link per la password: per IP e per indirizzo email.
        RateLimiter::for('password-reset', function (Request $request) {
            $email = LoginThrottle::emailFrom($request);

            return [
                Limit::perMinute(3)->by('reset:ip:'.ClientNetwork::key($request->ip())),
                Limit::perHour(10)->by('reset:ip-hour:'.ClientNetwork::key($request->ip())),
                Limit::perHour(5)->by('reset:email:'.$email),
            ];
        });

        RateLimiter::for('sensitive', function (Request $request) {
            return Limit::perMinute(10)->by('sensitive:'.($request->user()?->getKey() ?? $request->ip()));
        });

        RateLimiter::for('uploads', function (Request $request) {
            return Limit::perMinute(30)->by('uploads:'.($request->user()?->getKey() ?? $request->ip()));
        });
    }
}
