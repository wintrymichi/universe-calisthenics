<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Ora di apertura di un modulo pubblico, cifrata con la chiave del sito, in un campo nascosto.
 * Non serve una sessione (chi visita il sito non riceve cookie). Un programma che invia il modulo
 * senza averlo aperto, o un attimo dopo, si riconosce: il campo manca, non è valido, o è troppo recente.
 */
class FormTimer
{
    public static function token(): string
    {
        return Crypt::encryptString('form|'.now()->getTimestamp());
    }

    /**
     * Secondi passati da quando il modulo è stato aperto, o null se il campo non è valido.
     */
    public static function secondsSince(mixed $token): ?int
    {
        if (! is_string($token) || $token === '' || strlen($token) > 1000) {
            return null;
        }

        try {
            $value = Crypt::decryptString($token);
        } catch (DecryptException) {
            return null;
        }

        if (! preg_match('/^form\|(\d{1,12})$/', $value, $match)) {
            return null;
        }

        return now()->getTimestamp() - (int) $match[1];
    }
}
