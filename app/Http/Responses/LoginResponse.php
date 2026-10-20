<?php

namespace App\Http\Responses;

use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

/**
 * Dopo il login: prima il cambio della password temporanea, poi (per gli admin) la 2FA,
 * poi l'area giusta per il ruolo.
 */
class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function toResponse($request)
    {
        $user = $request->user();

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        if ($user->isAdmin() && ! $user->hasConfirmedTwoFactor()) {
            return redirect()->route('two-factor.setup');
        }

        return redirect()->intended(self::homeFor($user));
    }

    public static function homeFor($user): string
    {
        return $user->isAdmin() ? route('admin.dashboard') : route('client.plans.index');
    }
}
