# Installazione su un hosting condiviso (Hostpoint)

Su un hosting condiviso non si è amministratori del server: `scripts/linux/installa.sh` e
`scripts/linux/aggiorna.sh` non funzionano, perché chiedono `sudo`. Qui ci sono i passi per Hostpoint;
su altri hosting cambiano solo i nomi nel pannello e gli indirizzi dei server.

Che cosa offre Hostpoint (pagine di aiuto lette il 4.11.2026): PHP 8.3 predefinito (anche 8.4 e 8.5)
con PHP-FPM, SSH, Composer, MariaDB con `mysql` e `mysqldump`, cron dal pannello, invio email sulla
porta 587. I server usano FreeBSD. Node non c'è: CSS e JavaScript li compila GitHub (vedi sotto).

## In breve: un comando solo

```sh
cd ~/universe-calisthenics
scripts/hosting/pubblica.sh            # la prima volta installa, poi aggiorna; controlla tutto
scripts/hosting/pubblica.sh --apri     # apre il sito a tutti (fine della manutenzione)
scripts/hosting/pubblica.sh --chiudi   # lo richiude per manutenzione, con un link per entrare tu
scripts/hosting/pubblica.sh --stato    # aperto o chiuso? rifà tutti i controlli
```

`pubblica.sh` lancia `installa.sh` (se il sito non è ancora installato) o `aggiorna.sh` (se lo è),
poi:

1. scrive in `public/.user.ini` le impostazioni di PHP per le foto (16M per foto, 64M per invio,
   256M di memoria, 20 file): è lo stesso file che scrive il pannello in «PHP Settings», e si cambiano
   solo queste righe;
2. controlla PHP, `.env` (debug spento, produzione, permessi 600) e se il cron gira;
3. prova il sito dal web: home aperta o chiusa come deve, pagina `/up`, `http://` che porta a
   `https://`, che `/.env`, `/composer.json`, `/.git/config`, `/artisan`, i log e `vendor` **non** si
   possano scaricare, che il CSS si carichi e che la cartella delle foto non dia errore 500;
4. lancia `php artisan uc:controlla` e dice che cosa resta da fare nel pannello.

Se qualcosa va corretto lo scrive in rosso («DA CORREGGERE») ed esce con errore. Le altre opzioni
passano a `installa.sh` o `aggiorna.sh` (per esempio `--token`, `--forza`, `--aperto`).

### Sito chiuso finché non è pronto

Alla **prima installazione** il sito resta chiuso per manutenzione (`php artisan down` con un codice
segreto): i visitatori vedono «Il nuovo sito arriva a breve» (senza codice di errore), e alla fine lo script mostra un link come
`https://dominio/1a2b3c…`. Aprendolo, quel browser entra nel sito per 12 ore (poi si riapre il link):
si va su `/accedi`, si caricano foto e testi dal pannello e si controlla tutto. Quando è pronto:

```sh
scripts/hosting/pubblica.sh --apri
```

Con `--chiudi` (per esempio per un lavoro lungo) la pagina dice invece «Sito in manutenzione».
Gli aggiornamenti non riaprono un sito chiuso: restano chiusi con lo stesso link. Per riavere il link
`scripts/hosting/pubblica.sh --stato`. Il link non va dato a nessuno. Le foto (`/media/…`) e il CSS
sono file e si vedono anche con il sito chiuso. Con il sito chiuso il backup di ogni notte continua;
le altre operazioni automatiche (pulizie, avvisi) riprendono all'apertura.

Per aprire subito senza manutenzione: `scripts/hosting/pubblica.sh --aperto` alla prima installazione.

### Che cosa resta a mano nel pannello

Da SSH non si possono fare (lo script le ricorda alla fine):

- il **cronjob** («Advanced» → «Cronjob Manager», vedi sotto): lo script controlla se gira, perché il
  sito ogni 5 minuti segna l'ora in `storage/framework/schedule-ultimo-giro` (anche `uc:controlla` lo
  dice);
- versione di PHP e **certificato SSL** del sito («Websites»);
- creare database, casella email, sito e accesso SSH (prima di tutto, vedi «Prima installazione»).

## CSS e JavaScript compilati

A ogni modifica del ramo principale il workflow `.github/workflows/compilato.yml` compila
`public/build` e lo pubblica da solo nel ramo `compilato` del repository, con il file `COMMIT` che
dice da quale versione viene. L'hosting lo scarica con git, senza Node. Il ramo ha un solo commit,
sostituito ogni volta: non va unito al ramo principale.

## Prima installazione

Nel pannello di Hostpoint: «Advanced» → «SSH Access» attivo, «Password Change» per la password
dell'account principale, «Databases» per un database e il suo utente, «Websites» per il sito del
dominio (Hostpoint crea la cartella del sito, per esempio `~/www/universecalisthenics.ch/htdocs`:
il pannello la mostra come `/www/universecalisthenics.ch/htdocs`). Poi, in SSH
(`ssh UTENTE@UTENTE.ssh.cloud.hostpoint.ch`):

```sh
cd ~
git clone https://github.com/wintrymichi/universe-calisthenics.git
cd universe-calisthenics
scripts/hosting/pubblica.sh
```

(`pubblica.sh` qui lancia `installa.sh` e poi fa i controlli; si può lanciare anche
`scripts/hosting/installa.sh` da solo.)

Il progetto va **fuori** da `~/www`: così `.env`, `storage` e `vendor` non sono raggiungibili dal
web neanche se `~/www` o un altro sito dell'account fossero serviti per intero (lo script si rifiuta
di partire dentro `~/www`). Il repository è privato: quando git chiede utente e password si scrivono
il nome GitHub e un token (PAT) con il solo permesso «Contents: Read-only» su questo repository; lo
script chiede lo stesso token una volta e lo ricorda per gli aggiornamenti.

`installa.sh`, senza `sudo`:

1. controlla PHP (8.3 o più, estensioni, Argon2id: se manca usa bcrypt), `mysql`, `mysqldump`, Composer;
2. scarica il ramo `compilato` e controlla che `COMMIT` sia la versione scaricata (se GitHub sta
   ancora compilando si ferma: si rilancia dopo un paio di minuti);
3. `composer install --no-dev`, mette CSS e JavaScript in `public/build`;
4. chiede indirizzo del sito, dati del database (prova a collegarsi) e della casella email con cui il
   sito spedisce, e scrive il `.env` (permessi 600) con i valori per Hostpoint: `asmtp.mail.hostpoint.ch`
   porta 587, backup cifrati in `~/backup-sito` con una password casuale;
5. `key:generate`, `migrate`, `db:seed`, cache;
6. se non c'è ancora un amministratore lo crea (chiede nome, cognome, email) e mostra **una volta
   sola** la password temporanea;
7. chiede la cartella del sito come la mostra il pannello (`universecalisthenics.ch/htdocs`,
   `/www/universecalisthenics.ch/htdocs` o solo `universecalisthenics.ch` se non c'è una
   sottocartella) e la sostituisce con un collegamento a `public/`; quello che c'era resta come
   `htdocs-prima` (non più online). La cartella si ricorda in `~/.universe-calisthenics/cartella-sito`;
8. chiude il sito per manutenzione prima di collegarlo (vedi «Sito chiuso finché non è pronto»;
   con `--aperto` no);
9. lancia `uc:controlla` e dice che cosa resta da fare nel pannello (cron e impostazioni di PHP).

Se si ferma per un errore, dopo averlo corretto si rilancia: tiene i valori già scritti nel `.env` e
non crea un secondo amministratore. Ogni dato si può dare anche come opzione (`--aiuto`).

### La cartella del dominio

Il dominio deve aprire solo `public/`. Lo script mette il collegamento da solo
(`--cartella-sito universecalisthenics.ch/htdocs` per non farselo chiedere); a mano sono questi
comandi (qui la cartella del sito è `~/www/universecalisthenics.ch/htdocs`):

```sh
cd ~/www/universecalisthenics.ch
mv htdocs htdocs-prima
ln -s ~/universe-calisthenics/public htdocs
```

Se il sito non si apre (il server web non segue il collegamento), chiedi al supporto di Hostpoint di
impostare come cartella del sito `/home/UTENTE/universe-calisthenics/public`.

Prova: `https://dominio/composer.json` e `https://dominio/.env` devono dare un errore, non del testo.

### PHP e cron

«Websites» → «Web settings»: versione PHP «Default» (8.3), e nella scheda «PHP Settings»
`upload_max_filesize=16M`, `post_max_size=64M`, `memory_limit=256M`, `max_file_uploads=20`
(`pubblica.sh` le scrive già da solo in `public/.user.ini`, che è lo stesso file).

«Advanced» → «Cronjob Manager», ogni minuto (o ogni 5: le operazioni del sito sono a orari multipli di 5).
Dopo 5 minuti `scripts/hosting/pubblica.sh --stato` deve dire «il cron gira»:

```
cd /home/UTENTE/universe-calisthenics && /usr/local/bin/php artisan schedule:run >/dev/null 2>&1
```

Con PHP-FPM le email per la password partono subito, senza coda; il cron serve per backup e pulizie.

## Aggiornare

Con `scripts/hosting/pubblica.sh` (aggiorna e poi controlla), oppure direttamente:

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

Se il sito era chiuso per manutenzione prima dell'aggiornamento resta chiuso, con lo stesso link
(la prova di `/up` entra dal link segreto).

Se un passo non riesce rimette codice, librerie, CSS/JS e database di prima e riaccende il sito. Il
registro è in `~/.universe-calisthenics/aggiornamento.log`; il token (se salvato) in
`~/.universe-calisthenics/github-token`, leggibile solo dal tuo utente.

Se l'indirizzo `APP_URL` non si raggiunge dall'hosting (per esempio il dominio punta ancora al vecchio
sito), lo script lo segnala e non torna indietro: prova il sito dal browser.

Il token si cancella con `scripts/hosting/aggiorna.sh --dimentica-token`.
