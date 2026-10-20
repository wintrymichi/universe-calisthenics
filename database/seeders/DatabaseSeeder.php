<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Contenuti del sito sempre; utenti di prova solo in locale, con password temporanee casuali.
     * In produzione il primo amministratore si crea con: php artisan uc:crea-admin
     */
    public function run(): void
    {
        $this->call(ContentSeeder::class);

        if (! app()->environment('local')) {
            return;
        }

        if (User::exists()) {
            $this->command?->line('  Utenti già presenti: nessun utente di prova aggiunto.');

            return;
        }

        $accounts = [
            ['first_name' => 'Prova', 'last_name' => 'Amministratore', 'email' => 'admin@example.test', 'role' => User::ROLE_ADMIN],
            ['first_name' => 'Prova', 'last_name' => 'Cliente', 'email' => 'cliente@example.test', 'role' => User::ROLE_CLIENT],
        ];

        foreach ($accounts as $account) {
            $password = TemporaryPassword::generate();

            User::create([
                ...$account,
                'password' => $password,
                'is_active' => true,
                'must_change_password' => true,
                'temporary_password_expires_at' => now()->addDays(TemporaryPassword::VALID_DAYS),
            ]);

            $this->command?->warn("  {$account['email']}: password temporanea {$password}");
        }
    }
}
