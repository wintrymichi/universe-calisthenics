<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Protezione CSRF su ogni richiesta che modifica dati. Il token viaggia solo nei moduli:
 * il cookie XSRF-TOKEN, pensato per i framework JavaScript, qui non serve e non viene creato.
 * Da Laravel 13 si accettano anche le richieste che il browser dichiara dello stesso sito
 * (intestazione Sec-Fetch-Site: same-origin, che una pagina di un altro sito non può falsificare).
 */
class VerifyCsrfToken extends PreventRequestForgery
{
    protected $addHttpCookie = false;

    /**
     * Il modulo di contatto del sito pubblico non ha token: chi lo usa non ha una sessione (né un
     * cookie) in cui ricordarlo. Le sue protezioni sono in ContactMessageController.
     */
    protected function inExceptArray($request)
    {
        return $request->routeIs('contact.send') || parent::inExceptArray($request);
    }
}
