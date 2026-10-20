<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;

/**
 * Protezione CSRF su ogni richiesta che modifica dati. Il token viaggia solo nei moduli:
 * il cookie XSRF-TOKEN, pensato per i framework JavaScript, qui non serve e non viene creato.
 */
class VerifyCsrfToken extends ValidateCsrfToken
{
    protected $addHttpCookie = false;
}
