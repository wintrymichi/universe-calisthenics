# Universe Calisthenics

Sito della palestra Universe Calisthenics di Paradiso: sito pubblico, area clienti con le
schede di allenamento e pannello di gestione. Laravel 13 e PHP 8.3; in produzione MySQL o MariaDB.

## Com'è fatto

| Parte | Indirizzi | Codice |
| --- | --- | --- |
| Sito pubblico | `/`, `/abbonamenti`, `/orari`, `/contatti`, `/privacy` e le pagine create dal pannello | `routes/public.php`, `app/Http/Controllers/Site`, `resources/views/site` |
| Accesso, password, 2FA | `/accedi`, `/password/dimenticata`, `/account/…` | `routes/auth.php`, `app/Http/Controllers/Account`, `app/Http/Controllers/Auth`, `resources/views/auth` |
| Area clienti | `/area-clienti` | `routes/client.php`, `app/Http/Controllers/Client`, `resources/views/client` |
| Pannello di gestione | `/gestione` | `routes/admin.php`, `app/Http/Controllers/Admin`, `resources/views/admin` |
| Contenuti modificabili | | `app/Content` (campi dei moduli e regole), tabella `content_entries` (bozza, versione pubblicata, versioni precedenti) |
| Foto del sito | `/media/…` | `public/media`, ricodificate in WebP |
| Allegati delle schede | solo attraverso i controller | `storage/app/private`, fuori dalla cartella pubblica |
| Configurazione | | `.env` (mai nel repository), `config/` |
| Vecchio sito | | `legacy/`, vedi [legacy/README.md](legacy/README.md) |

Ci sono due ruoli. Il **cliente** vede solo le proprie schede pubblicate. L'**amministratore** modifica
tutto e deve usare la verifica in due passaggi (2FA). Gli account li crea la palestra: non c'è registrazione.

Il sito pubblico e l'area clienti funzionano senza JavaScript. L'unico script del sito pubblico è
Google Analytics, solo se in «Contatti e impostazioni» c'è un ID di misurazione
(`App\Support\Analytics`). Il pannello usa un piccolo script (`resources/js/admin.js`) per l'editor
di testo, gli avvisi e la sessione tenuta aperta mentre si scrive.

## Installazione automatica

Due script installano tutto (PHP, database, server web, HTTPS, avvio automatico) e altri due
aggiornano il sito alle versioni nuove. Guida completa: [installazione-automatica.md](docs/installazione-automatica.md).

**Linux** (Ubuntu, Debian, Rocky/Alma, Fedora):

```sh
git clone https://github.com/wintrymichi/universe-calisthenics.git
cd universe-calisthenics
sudo scripts/linux/installa.sh                                   # HTTPS con l'IP del server
sudo scripts/linux/installa.sh --porta-http 8080 --porta-https 8443   # se la 80/443 sono già occupate
sudo scripts/linux/installa.sh --http-lan                        # solo prove in rete locale, senza HTTPS
```

Su un server che fa già altro lo script usa il MySQL/MariaDB e il server web che ci sono, non toglie
pacchetti e non tocca gli altri siti; il sito gira con un utente e un pool PHP suoi. Poi:

```sh
sudo universe-artisan uc:sblocca-admin nome@esempio.ch     # i comandi artisan, da qualsiasi cartella
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh stato|avvia|ferma|avvio-automatico attiva|disattiva
```

Il sito installato sta in `/var/www/universe-calisthenics` (non nella cartella clonata), i segreti in
`/root/universe-calisthenics-credenziali.txt`. Per aggiornare: `sudo scripts/linux/aggiorna.sh` dalla
cartella clonata. Lo script scarica la versione nuova, fa un backup, aggiorna e, se qualcosa va storto,
rimette da solo la versione di prima.

**Windows** 10/11: doppio clic su `scripts\windows\installa.bat` (con `-HttpLan` per le prove senza HTTPS);
poi `avvia.bat`, `ferma.bat`, `stato.bat`, `avvio-automatico.bat attiva|disattiva`, e `aggiorna.bat`
per le versioni nuove.

## Provarlo sul proprio computer, a mano

Servono PHP 8.3 (con le estensioni gd, zip, sodium e pdo_sqlite), Composer e Node 22.

```sh
composer install
npm ci && npm run build
cp .env.example .env
```

Nel file `.env` per il computer locale: `APP_ENV=local`, `APP_DEBUG=true`, `APP_URL=http://127.0.0.1:8000`,
`DB_CONNECTION=sqlite` (togli le altre righe `DB_`), `SESSION_SECURE_COOKIE=false`, `MAIL_MAILER=log`.

```sh
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Il seeder carica i contenuti del vecchio sito e, solo in locale, crea due account di prova
(`admin@example.test` e `cliente@example.test`) con password temporanee casuali mostrate nel terminale.

## Comandi

Sul server installato con lo script si lanciano come `sudo universe-artisan …` invece di `php artisan …`.

| Comando | A cosa serve |
| --- | --- |
| `php artisan test` | Test automatici: accesso, permessi, upload, contenuti, header di sicurezza |
| `php artisan uc:crea-admin` | Crea un amministratore con una password temporanea (il primo si crea così, sul server) |
| `php artisan uc:sblocca-admin email` | Recupero d'emergenza: password temporanea nuova, 2FA da riattivare, blocco dei tentativi tolto |
| `php artisan uc:controlla` | Controlla che la configurazione del server sia sicura |
| `php artisan uc:pulisci-registro` | Cancella il registro attività più vecchio di `AUDIT_RETENTION_DAYS` (parte da solo ogni notte) |
| `php artisan backup:run` | Backup cifrato di database e file (parte da solo ogni notte) |

A ogni push GitHub esegue test, build e controllo delle vulnerabilità delle dipendenze
(`.github/workflows/ci.yml`); Dependabot propone gli aggiornamenti ogni settimana.

## Documentazione

- [Installazione automatica (Linux e Windows)](docs/installazione-automatica.md)
- [Installazione sul server, a mano](docs/installazione.md)
- [Installazione su un hosting condiviso (Hostpoint)](docs/hosting.md)
- [Sicurezza: cosa è stato fatto e come](docs/sicurezza.md)
- [Backup e ripristino](docs/backup.md)
- [Dati personali (LPD e GDPR)](docs/privacy.md)
- [Guida al pannello](docs/pannello.md)
