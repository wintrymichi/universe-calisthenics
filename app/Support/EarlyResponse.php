<?php

namespace App\Support;

/**
 * Se PHP può chiudere la risposta prima del lavoro "dopo la risposta". Lo fanno PHP-FPM
 * (fastcgi_finish_request) e LiteSpeed (litespeed_finish_request). Con mod_php o php-cgi il browser
 * aspetta anche quel lavoro, e il tempo di risposta rivelerebbe che cosa è successo.
 */
class EarlyResponse
{
    public function available(): bool
    {
        return function_exists('fastcgi_finish_request')
            || function_exists('litespeed_finish_request')
            // Test, comandi e server di sviluppo (php artisan serve): non sono il sito pubblicato.
            || in_array(PHP_SAPI, ['cli', 'cli-server', 'phpdbg'], true);
    }
}
