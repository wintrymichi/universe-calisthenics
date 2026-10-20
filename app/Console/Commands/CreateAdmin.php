<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\TemporaryPassword;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Crea un amministratore dalla riga di comando: serve per il primo accesso al pannello,
 * quando non esiste ancora nessuno che possa crearlo dall'interfaccia.
 */
class CreateAdmin extends Command
{
    protected $signature = 'uc:crea-admin
        {--nome= : Nome}
        {--cognome= : Cognome}
        {--email= : Indirizzo email}';

    protected $description = 'Crea un amministratore con una password temporanea (al primo accesso sceglie la sua e attiva la 2FA)';

    public function handle(AuditLogger $audit): int
    {
        $data = [
            'first_name' => trim((string) ($this->option('nome') ?? $this->ask('Nome'))),
            'last_name' => trim((string) ($this->option('cognome') ?? $this->ask('Cognome'))),
            'email' => Str::lower(trim((string) ($this->option('email') ?? $this->ask('Email')))),
        ];

        $validator = Validator::make($data, [
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'max:190', 'email:rfc', Rule::unique('users', 'email')],
        ], ['email.unique' => 'Questa email è già usata da un altro account.'], [
            'first_name' => 'nome', 'last_name' => 'cognome', 'email' => 'email',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $temporary = TemporaryPassword::generate();

        $admin = User::create([
            ...$data,
            'role' => User::ROLE_ADMIN,
            'password' => $temporary,
            'is_active' => true,
            'must_change_password' => true,
            'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
        ]);

        $audit->log('admin.created', $admin, $admin->fullName().' (da riga di comando)');

        $this->info('Amministratore creato: '.$admin->email);
        $this->line('Password temporanea: '.$temporary);
        $this->line('Vale '.TemporaryPassword::VALID_DAYS.' giorni e non verrà più mostrata. Al primo accesso si sceglie la password e si attiva la verifica in due passaggi.');

        return self::SUCCESS;
    }
}
