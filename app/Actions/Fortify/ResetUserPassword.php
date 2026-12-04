<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\LoginThrottle;
use App\Support\PasswordRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

class ResetUserPassword implements ResetsUserPasswords
{
    public function __construct(protected AuditLogger $audit) {}

    /**
     * @param  array<string, string>  $input
     */
    public function reset(User $user, array $input): void
    {
        Validator::make($input, ['password' => PasswordRules::rules()])->validate();

        $user->forceFill([
            'password' => $input['password'],
            'must_change_password' => false,
            'temporary_password_expires_at' => null,
        ])->save();

        // Chiude tutte le sessioni aperte con la vecchia password.
        DB::table('sessions')->where('user_id', $user->getKey())->delete();
        // Con il link dell'email ha dimostrato di essere il titolare: il blocco per troppi tentativi si toglie.
        LoginThrottle::clearAccount($user->email);

        $this->audit->log('password.reset', $user, null, $user);
    }
}
