<?php

namespace App\Support;

/**
 * Prove in rete locale senza certificato (ALLOW_HTTP_LAN=true): il cookie di sessione viaggia
 * anche in HTTP, così l'accesso funziona da un indirizzo come http://192.168.1.20.
 * In produzione l'impostazione non ha mai effetto: il sito resta solo HTTPS e uc:controlla la segnala.
 */
class HttpLan
{
    public static function requested(): bool
    {
        return (bool) config('app.allow_http_lan');
    }

    public static function enabled(): bool
    {
        return self::requested() && ! app()->isProduction();
    }
}
