<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    /**
     * Minimo 12 caratteri. In produzione si rifiutano anche le password comparse in violazioni note
     * (il controllo invia solo i primi 5 caratteri dell'hash SHA-1, mai la password).
     */
    public static function rules(): array
    {
        $rule = Password::min(12)->max(128);

        if (app()->isProduction() && config('auth.check_breached_passwords', true)) {
            $rule = $rule->uncompromised();
        }

        return ['required', 'string', $rule, 'confirmed'];
    }
}
