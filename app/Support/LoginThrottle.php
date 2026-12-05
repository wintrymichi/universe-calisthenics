<?php

namespace App\Support;

use App\Models\User;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Limiti ai tentativi di accesso. Da un browser sconosciuto valgono tre limiti: per account e IP,
 * per account da qualunque IP e per IP su qualunque account. Il browser in cui l'account ha già
 * fatto l'accesso completo (password e, per gli amministratori, codice 2FA) riceve un cookie
 * "dispositivo" e ha limiti suoi: chi prova password a caso su un'email blocca solo i browser
 * sconosciuti, non il titolare dell'account dal suo solito browser (OWASP, "device cookies").
 */
final class LoginThrottle
{
    public const LIMITER = 'login';

    public const DEVICE_COOKIE = 'uc_dispositivo';

    private const DEVICE_DAYS = 180;

    /**
     * @return array<int, Limit>
     */
    public static function limits(Request $request, Closure $tooMany): array
    {
        $email = self::emailFrom($request);
        $device = self::trustedDevice($request, $email);

        if ($device !== null) {
            return [
                Limit::perMinute(5)->by('login:device:'.$device)->response($tooMany),
                Limit::perHour(20)->by('login:device-hour:'.$device)->response($tooMany),
            ];
        }

        // Con IPv6 conta il blocco /64, non il singolo indirizzo (vedi ClientNetwork).
        $ip = ClientNetwork::key($request->ip());

        return [
            Limit::perMinute(5)->by('login:email-ip:'.$email.'|'.$ip)->response($tooMany),
            Limit::perMinutes(15, 10)->by(self::accountKey($email))->response($tooMany),
            Limit::perHour(60)->by('login:ip:'.$ip)->response($tooMany),
        ];
    }

    /**
     * Toglie il blocco "per account" (per esempio dopo uno sblocco da parte di un amministratore).
     */
    public static function clearAccount(string $email): void
    {
        // Stessa chiave che usa il middleware throttle per i limiti con nome.
        RateLimiter::clear(md5(self::LIMITER.self::accountKey(self::normalize($email))));
    }

    /**
     * Dopo un accesso completo: il browser diventa "conosciuto" per questo account.
     */
    public static function trustDevice(User $user): void
    {
        // Il cookie è cifrato da Laravel; HttpOnly, Secure e SameSite come quello di sessione.
        Cookie::queue(self::DEVICE_COOKIE, self::account($user->email).'|'.Str::random(32), self::DEVICE_DAYS * 24 * 60);
    }

    /**
     * L'email del modulo; un valore che non è testo (per esempio email[]=…) conta come vuoto.
     */
    public static function emailFrom(Request $request): string
    {
        $email = $request->input('email');

        return is_string($email) ? self::normalize($email) : '';
    }

    private static function trustedDevice(Request $request, string $email): ?string
    {
        $value = $request->cookie(self::DEVICE_COOKIE);

        if (! is_string($value) || $email === '' || ! str_contains($value, '|')) {
            return null;
        }

        [$account, $device] = explode('|', $value, 2);

        return $device !== '' && hash_equals(self::account($email), $account) ? $device : null;
    }

    private static function accountKey(string $email): string
    {
        return 'login:email:'.$email;
    }

    private static function account(string $email): string
    {
        return hash_hmac('sha256', self::normalize($email), (string) config('app.key'));
    }

    private static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }
}
