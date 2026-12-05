<?php

namespace App\Support;

/**
 * La "connessione" di chi visita, per i limiti ai tentativi. Con IPv4 è l'indirizzo. Con IPv6 una
 * sola connessione di casa o un solo server riceve di solito un blocco /64 intero (miliardi di
 * indirizzi): contare l'indirizzo esatto permetterebbe di aggirare i limiti cambiandolo a ogni
 * richiesta, quindi si conta il blocco /64. Per i limiti più larghi c'è anche il blocco /48, quello
 * che un provider assegna a un cliente.
 */
final class ClientNetwork
{
    /**
     * Indirizzo IPv4, o blocco /64 per IPv6 (es. "2001:db8:1:2::/64").
     */
    public static function key(?string $ip): string
    {
        return self::prefix($ip, 64);
    }

    /**
     * Indirizzo IPv4, o blocco /48 per IPv6 (es. "2001:db8:1::/48").
     */
    public static function wide(?string $ip): string
    {
        return self::prefix($ip, 48);
    }

    private static function prefix(?string $ip, int $bits): string
    {
        $ip = (string) $ip;

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }

        $packed = inet_pton($ip);

        // Un indirizzo IPv4 scritto come IPv6 (::ffff:203.0.113.9) resta l'indirizzo IPv4.
        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            return inet_ntop(substr($packed, 12));
        }

        $bytes = intdiv($bits, 8);

        return inet_ntop(substr($packed, 0, $bytes).str_repeat("\0", 16 - $bytes)).'/'.$bits;
    }
}
