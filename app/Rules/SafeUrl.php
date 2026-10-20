<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Link ammessi nei contenuti: pagine del sito (/...), siti esterni in http(s), email e telefono.
 * Niente javascript:, data: o indirizzi che iniziano con // (andrebbero su un altro sito).
 */
class SafeUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isSafe($value)) {
            $fail('Il campo :attribute deve essere una pagina del sito (/contatti), un indirizzo web (https://...), un\'email (mailto:...) o un telefono (tel:...).');
        }
    }

    public static function isSafe(string $value): bool
    {
        $value = trim($value);

        if (preg_match('#^/(?![/\\\\])[^\s<>"]*$#', $value) || preg_match('/^#[A-Za-z0-9_-]+$/', $value)) {
            return true;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return match ($scheme) {
            'http', 'https' => filter_var($value, FILTER_VALIDATE_URL) !== false && ! preg_match('/[\s<>"]/', $value),
            'mailto' => filter_var(substr($value, 7), FILTER_VALIDATE_EMAIL) !== false,
            'tel' => (bool) preg_match('/^tel:\+?[0-9 ().-]{3,30}$/', $value),
            default => false,
        };
    }
}
