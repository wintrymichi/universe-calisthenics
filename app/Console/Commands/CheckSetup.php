<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\HttpLan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Controlla la configurazione del server prima della messa online e dopo ogni modifica al file .env.
 * Esce con errore se manca qualcosa di indispensabile per la sicurezza.
 */
class CheckSetup extends Command
{
    protected $signature = 'uc:controlla';

    protected $description = 'Verifica le impostazioni di sicurezza del server (HTTPS, sessioni, password, email, backup)';

    private int $errors = 0;

    public function handle(): int
    {
        $production = app()->isProduction();

        $this->check('Ambiente di produzione (APP_ENV=production)', $production, 'warn', 'APP_ENV è "'.app()->environment().'"');
        $this->check('Modalità debug spenta (APP_DEBUG=false)', ! config('app.debug'), $production ? 'error' : 'warn', 'con il debug acceso gli errori mostrano dettagli tecnici');
        $this->check('Chiave dell\'applicazione (APP_KEY)', filled(config('app.key')), 'error', 'genera la chiave con php artisan key:generate');
        $this->check('Indirizzo del sito in HTTPS (APP_URL)', str_starts_with((string) config('app.url'), 'https://'), $production ? 'error' : 'warn', 'APP_URL deve iniziare con https://');

        $this->check('HTTP in rete locale spento (ALLOW_HTTP_LAN)', ! HttpLan::requested(), $production ? 'error' : 'warn', $production ? 'in produzione viene ignorato, ma va tolto dal .env' : 'il sito accetta HTTP: solo per prove in rete locale');
        $this->check('Cookie di sessione solo HTTPS (SESSION_SECURE_COOKIE)', (bool) config('session.secure'), $production ? 'error' : 'warn');
        $this->check('Cookie di sessione HttpOnly e SameSite=Strict', config('session.http_only') && config('session.same_site') === 'strict', 'error');
        $this->check('Sessioni cifrate (SESSION_ENCRYPT)', (bool) config('session.encrypt'), 'warn');
        $this->check('Scadenza per inattività', (int) config('session.lifetime') <= 240 && (int) config('session.admin_idle_minutes') <= 60, 'warn', 'SESSION_LIFETIME oltre 240 minuti o SESSION_ADMIN_IDLE_MINUTES oltre 60');

        $this->checkHashing();
        $this->checkMail($production);
        $this->checkProxies();
        $this->checkBackups();

        $this->check('Livello dei log (LOG_LEVEL non "debug")', config('logging.channels.'.config('logging.default').'.level', 'debug') !== 'debug', 'warn', 'i log in debug sono più verbosi del necessario');
        $this->check('Cartella degli allegati scrivibile', is_writable(storage_path('app/private')) || (! is_dir(storage_path('app/private')) && is_writable(storage_path('app'))), 'error', storage_path('app/private'));
        $this->check('Protezione della cartella delle foto (public/media/.htaccess)', is_file(public_path('media/.htaccess')), 'warn', 'serve con Apache; con nginx vedi docs/installazione.md');
        $this->check('Configurazione in cache (php artisan config:cache)', app()->configurationIsCached(), $production ? 'warn' : 'info');

        $this->checkScheduler();
        $this->checkAdmins();

        $this->newLine();

        if ($this->errors > 0) {
            $this->error("Da correggere: {$this->errors}. Vedi docs/installazione.md.");

            return self::FAILURE;
        }

        $this->info('Nessun errore bloccante.');

        return self::SUCCESS;
    }

    private function checkHashing(): void
    {
        $driver = (string) config('hashing.driver');

        try {
            $works = Hash::check('controllo', Hash::make('controllo'));
        } catch (Throwable) {
            $works = false;
        }

        if ($driver === 'argon2id') {
            $this->check('Password con Argon2id', defined('PASSWORD_ARGON2ID') && $works, 'error', 'questo PHP non supporta Argon2id: usa HASH_DRIVER=bcrypt (vedi docs/sicurezza.md)');
        } elseif ($driver === 'bcrypt') {
            $rounds = (int) config('hashing.bcrypt.rounds');
            $this->check('Password con bcrypt (costo '.$rounds.')', $works && $rounds >= 12, 'error', 'BCRYPT_ROUNDS deve essere almeno 12');
        } else {
            $this->check('Algoritmo delle password', false, 'error', 'HASH_DRIVER deve essere argon2id o bcrypt');
        }
    }

    private function checkMail(bool $production): void
    {
        $from = (string) config('mail.from.address');

        $this->check('Mittente delle email (MAIL_FROM_ADDRESS)', filter_var($from, FILTER_VALIDATE_EMAIL) !== false && ! Str::endsWith($from, ['@example.com', '@example.test']), 'error', 'senza un mittente valido i link per la password non partono');
        $this->check('Invio delle email attivo (MAIL_MAILER)', ! in_array(config('mail.default'), ['log', 'array'], true), $production ? 'error' : 'info', 'con "log" le email non partono');
    }

    private function checkProxies(): void
    {
        $proxies = config('trustedproxy.proxies');

        $this->check('Proxy fidati (TRUSTED_PROXIES diverso da "*")', ! in_array($proxies, ['*', '**'], true), 'error', 'con "*" chiunque può falsificare il proprio IP e aggirare i limiti ai tentativi');
    }

    private function checkBackups(): void
    {
        $this->check('Password dell\'archivio di backup (BACKUP_ARCHIVE_PASSWORD)', filled(config('backup.backup.password')), 'error', 'i backup contengono dati personali e vanno cifrati');

        foreach ((array) config('backup.backup.destination.disks') as $disk) {
            $root = (string) config("filesystems.disks.{$disk}.root", '');

            if ($root !== '') {
                $this->check("Backup fuori dalla cartella pubblica (disco {$disk})", ! str_starts_with(realpath($root) ?: $root, public_path()), 'error', $root);
            }

            try {
                $latest = collect(Storage::disk($disk)->allFiles(config('backup.backup.name')))
                    ->filter(fn ($file) => str_ends_with($file, '.zip'))
                    ->map(fn ($file) => Storage::disk($disk)->lastModified($file))
                    ->max();
            } catch (Throwable) {
                $latest = null;
            }

            $this->check("Backup recente sul disco {$disk}", $latest !== null && $latest > now()->subDays(2)->getTimestamp(), 'warn', $latest ? 'ultimo backup del '.date('d.m.Y H:i', (int) $latest) : 'nessun backup trovato: controlla il cron di php artisan schedule:run');
        }
    }

    private function checkScheduler(): void
    {
        $file = storage_path('framework/schedule-ultimo-giro');
        $last = is_file($file) ? (int) filemtime($file) : null;

        $this->check('Cron attivo (php artisan schedule:run)', $last !== null && $last > now()->subMinutes(15)->getTimestamp(), 'warn', $last ? 'ultimo giro del '.date('d.m.Y H:i', $last).': controlla il cron' : 'nessun giro registrato: aggiungi il cron (docs/hosting.md o docs/installazione.md)');
    }

    private function checkAdmins(): void
    {
        $admins = User::admins()->where('is_active', true)->get();

        $this->check('Almeno un amministratore attivo', $admins->isNotEmpty(), 'error', 'crealo con php artisan uc:crea-admin');

        $withoutTwoFactor = $admins->reject(fn (User $admin) => $admin->hasConfirmedTwoFactor());

        $this->check('2FA attiva per tutti gli amministratori', $withoutTwoFactor->isEmpty(), 'info', $withoutTwoFactor->count().' la configureranno al primo accesso (prima non vedono il pannello)');
    }

    private function check(string $label, bool $ok, string $level, ?string $hint = null): void
    {
        if ($ok) {
            $this->components->twoColumnDetail($label, '<fg=green;options=bold>OK</>');

            return;
        }

        if ($level === 'error') {
            $this->errors++;
        }

        $status = match ($level) {
            'error' => '<fg=red;options=bold>DA CORREGGERE</>',
            'warn' => '<fg=yellow;options=bold>ATTENZIONE</>',
            default => '<fg=gray>NOTA</>',
        };

        $this->components->twoColumnDetail($label.($hint ? " <fg=gray>({$hint})</>" : ''), $status);
    }
}
