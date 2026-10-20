<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\LoginThrottle;
use App\Support\TemporaryPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Recupero d'emergenza: un amministratore ha perso telefono e codici di recupero e non c'è
 * un altro amministratore che possa azzerargli la 2FA dal pannello. Serve l'accesso al server.
 */
class UnlockAdmin extends Command
{
    protected $signature = 'uc:sblocca-admin {email : Email dell\'amministratore}';

    protected $description = 'Azzera la 2FA di un amministratore, gli assegna una password temporanea e toglie il blocco dei tentativi di accesso';

    public function handle(AuditLogger $audit): int
    {
        $admin = User::admins()->where('email', Str::lower(trim((string) $this->argument('email'))))->first();

        if (! $admin) {
            $this->error('Nessun amministratore con questa email.');

            return self::FAILURE;
        }

        if (! $this->confirm('Azzerare la 2FA e la password di '.$admin->fullName().'?')) {
            return self::FAILURE;
        }

        $temporary = TemporaryPassword::generate();

        $admin->forceFill([
            'password' => $temporary,
            'is_active' => true,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        DB::table('sessions')->where('user_id', $admin->getKey())->delete();
        LoginThrottle::clearAccount($admin->email);

        $audit->log('admin.unlocked', $admin, $admin->fullName().' (da riga di comando)');

        $this->info('Fatto. Password temporanea: '.$temporary);
        $this->line('Al prossimo accesso '.$admin->first_name.' sceglie una nuova password e configura di nuovo la 2FA.');

        return self::SUCCESS;
    }
}
