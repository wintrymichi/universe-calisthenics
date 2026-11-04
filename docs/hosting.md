# Installazione su un hosting condiviso (Hostpoint)

Su un hosting condiviso non si è amministratori del server: `scripts/linux/installa.sh` e
`scripts/linux/aggiorna.sh` non funzionano, perché chiedono `sudo`. Qui ci sono i passi per Hostpoint;
su altri hosting cambiano solo i nomi nel pannello e gli indirizzi dei server.

Che cosa offre Hostpoint (pagine di aiuto lette il 4.11.2026): PHP 8.3 predefinito (anche 8.4 e 8.5)
con PHP-FPM, SSH, Composer, MariaDB con `mysql` e `mysqldump`, cron dal pannello, invio email sulla
porta 587. I server usano FreeBSD. Node non c'è: CSS e JavaScript li compila GitHub (vedi sotto).

## CSS e JavaScript compilati

A ogni modifica del ramo principale il workflow `.github/workflows/compilato.yml` compila
`public/build` e lo pubblica da solo nel ramo `compilato` del repository, con il file `COMMIT` che
dice da quale versione viene. L'hosting lo scarica con git, senza Node. Il ramo ha un solo commit,
sostituito ogni volta: non va unito al ramo principale.

## Prima installazione

Nel pannello di Hostpoint: «Advanced» → «SSH Access» attivo, «Password Change» per la password
dell'account principale, «Databases» per un database e il suo utente. Poi, in SSH
(`ssh UTENTE@UTENTE.ssh.cloud.hostpoint.ch`):

Il progetto va **fuori** da `~/www`: così `.env`, `storage` e `vendor` non sono raggiungibili dal
web neanche se `~/www` o un altro sito dell'account fossero serviti per intero.

```sh
cd ~
git clone https://github.com/wintrymichi/universe-calisthenics.git
cd universe-calisthenics
composer install --no-dev --optimize-autoloader
git fetch origin compilato
test "$(git show origin/compilato:COMMIT)" = "$(git rev-parse HEAD)" && echo "CSS e JavaScript: ok"
mkdir -p public/build
git archive origin/compilato | tar -xf - -C public/build
rm public/build/COMMIT
cp .env.example .env
chmod 600 .env
```

Se la riga `test` non stampa «CSS e JavaScript: ok», GitHub sta ancora compilando la versione appena
scaricata: aspetta un paio di minuti e rifai da `git fetch origin compilato`.

Il repository è privato: quando git chiede utente e password si scrivono il nome GitHub e un token
(PAT) con il solo permesso «Contents: Read-only» su questo repository.

Nel `.env`, oltre a quanto scritto in [installazione.md](installazione.md):

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://universecalisthenics.ch
DB_HOST=UTENTE.mysql.db.hostpoint.ch
MAIL_MAILER=smtp
MAIL_SCHEME=smtp
MAIL_HOST=asmtp.mail.hostpoint.ch
MAIL_PORT=587
BACKUP_LOCAL_PATH=/home/UTENTE/backup-sito
```

Se `php -r 'var_dump(defined("PASSWORD_ARGON2ID"));'` stampa `false`, aggiungi `HASH_DRIVER=bcrypt`.
Poi i comandi del «Primo avvio» di [installazione.md](installazione.md), da `key:generate` a
`uc:controlla` (prima `mkdir -p ~/backup-sito`).

### La cartella del dominio

Il dominio deve aprire solo `public/`. Nel pannello, «Websites», crea il sito per il dominio: Hostpoint
crea la cartella `~/www/<nome>` (qui `universecalisthenics.ch`). Mettici al suo posto un collegamento
a `public/`:

```sh
cd ~/www
mv universecalisthenics.ch universecalisthenics.ch-vuota
ln -s ~/universe-calisthenics/public universecalisthenics.ch
```

Se il sito non si apre (il server web non segue il collegamento), chiedi al supporto di Hostpoint di
impostare come cartella del sito `/home/UTENTE/universe-calisthenics/public`.

Prova: `https://dominio/composer.json` e `https://dominio/.env` devono dare un errore, non del testo.

### PHP e cron

«Websites» → «Web settings»: versione PHP «Default» (8.3), e nella scheda «PHP Settings»
`upload_max_filesize=16M`, `post_max_size=64M`, `memory_limit=256M`, `max_file_uploads=20`.

«Advanced» → «Cronjob Manager», ogni minuto (o ogni 5: le operazioni del sito sono a orari multipli di 5):

```
cd /home/UTENTE/universe-calisthenics && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

Con PHP-FPM le email per la password partono subito, senza coda; il cron serve per backup e pulizie.

## Aggiornare

```sh
cd ~/universe-calisthenics
scripts/hosting/aggiorna.sh --token      # la prima volta: chiede il token GitHub e lo ricorda
scripts/hosting/aggiorna.sh              # le volte dopo
scripts/hosting/aggiorna.sh --controlla  # dice solo se c'è una versione nuova
```

Lo script, senza `sudo`:

1. scarica le novità del ramo del sito e del ramo `compilato`; se CSS e JavaScript della versione nuova
   non sono ancora pronti (GitHub ci mette un paio di minuti dopo ogni modifica) si ferma senza toccare
   niente;
2. mette il sito in manutenzione e salva in `~/.universe-calisthenics/aggiornamenti/` il database
   (`mysqldump`) e quello che git non contiene: `.env`, `vendor`, `public/build`, `bootstrap/cache`.
   Tiene le ultime 3 copie;
3. porta il codice alla versione nuova, lancia `composer install`, sostituisce `public/build`,
   `php artisan migrate`, rifà le cache e riaccende il sito;
4. prova la pagina `/up` all'indirizzo `APP_URL` e lancia `uc:controlla`.

Se un passo non riesce rimette codice, librerie, CSS/JS e database di prima e riaccende il sito. Il
registro è in `~/.universe-calisthenics/aggiornamento.log`; il token (se salvato) in
`~/.universe-calisthenics/github-token`, leggibile solo dal tuo utente.

Se l'indirizzo `APP_URL` non si raggiunge dall'hosting (per esempio il dominio punta ancora al vecchio
sito), lo script lo segnala e non torna indietro: prova il sito dal browser.

Il token si cancella con `scripts/hosting/aggiorna.sh --dimentica-token`.
