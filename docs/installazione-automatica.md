# Installazione automatica

Due script installano il sito con tutte le dipendenze, senza passi a mano:

| Sistema | Script | Per che cosa |
| --- | --- | --- |
| Linux (server) | `scripts/linux/installa.sh` | Il sito vero, o un server di prova |
| Windows | `scripts\windows\installa.bat` | Un computer di prova, in casa o in palestra |

Si possono rilanciare quante volte si vuole: la seconda volta aggiornano il sito (codice, dipendenze,
tabelle del database) senza toccare dati, foto, allegati e segreti già creati.

## Linux

Serve un server con accesso `sudo` e collegamento a Internet. Lo script è stato provato da zero su
Ubuntu 22.04 e 24.04, Debian 12 e 13 e Rocky Linux 9, con nginx e con Apache; è pensato anche per
Alma Linux 8 e 9 e Fedora. Su Debian 13 usa il PHP 8.4 del sistema (supportato da Laravel 13), altrove
PHP 8.3 come nei test automatici. Si scarica il progetto da GitHub e si lancia lo script:

```sh
git clone https://github.com/wintrymichi/universe-calisthenics.git
cd universe-calisthenics
sudo scripts/linux/installa.sh --dominio universecalisthenics.ch --letsencrypt info@universecalisthenics.ch \
  --admin-email nome@universecalisthenics.ch --admin-nome Nome --admin-cognome Cognome \
  --mail-host mail.esempio.ch --mail-utente noreply@universecalisthenics.ch \
  --mail-mittente noreply@universecalisthenics.ch
```

La password della posta non va sulla riga di comando (finirebbe nella cronologia): lo script la chiede
mentre gira, oppure la legge da un file con `--mail-password-file /percorso/file`.

Senza opzioni installa in HTTPS con un certificato autofirmato, usando come indirizzo l'IP del server.
Tutte le opzioni: `scripts/linux/installa.sh --help`.

### Su un server che fa già altro

Lo script non toglie mai pacchetti e non ferma né cambia quello che c'è già:

- **database**: se c'è MySQL usa quello (crea solo un database e un utente in più); se c'è MariaDB usa
  MariaDB; se non c'è nulla installa MariaDB. Root deve poter entrare con `sudo mysql` (è così di serie su
  Debian e Ubuntu); altrimenti scrivi utente e password di un amministratore in `/root/.my.cnf`;
- **server web**: usa quello che risponde già sulle porte 80/443 (Apache o nginx) e aggiunge solo il sito;
  se ospita altri siti non tocca le loro impostazioni, i moduli e il sito predefinito;
- **porte occupate da altro** (per esempio Caddy, Traefik o un container): lo script si ferma prima di
  installare e chiede altre porte:

  ```sh
  sudo scripts/linux/installa.sh --porta-http 8080 --porta-https 8443
  ```

  Il sito risponde su `https://IP-DEL-SERVER:8443` (la 8080 rimanda lì);
- con un server web condiviso e un indirizzo IP servono altre porte o un nome (`--dominio`), perché con
  l'IP il sito prenderebbe il posto di quello che risponde ora;
- **PHP**: usa sempre `php8.3` (o la versione di PHP-FPM installata), anche se il comando `php` del
  server è un'altra versione;
- **PHP-FPM**: il sito ha un suo pool (`universe-calisthenics`) con un suo utente e un suo socket, e le
  impostazioni di PHP (dimensione dei caricamenti, memoria) valgono solo lì: le altre applicazioni non
  cambiano e non possono leggere il `.env`;
- se nginx o Apache rifiutano la configurazione del sito, lo script la toglie subito e gli altri siti
  continuano a funzionare; su un server condiviso li ricarica invece di riavviarli;
- `servizi.sh ferma` spegne solo il sito: database, PHP-FPM e server web condivisi restano accesi.

Che cosa fa, in ordine:

1. installa PHP 8.3 con le estensioni (dai pacchetti del sistema; se non c'è, dal repository di Ondřej Surý
   su Debian e Ubuntu o da Remi su Rocky/Alma), MariaDB (se non c'è già MySQL o MariaDB), nginx (o Apache
   con `--server apache`, oppure quello già presente) e cron;
2. installa Node 22 in `/opt/universe-calisthenics/node` e Composer 2, confrontandoli con il checksum
   SHA pubblicato sul sito ufficiale (scopre un download rovinato o manomesso per strada);
3. copia il progetto in `/var/www/universe-calisthenics` (si cambia con `--cartella`): solo `storage/`,
   `bootstrap/cache/` e `public/media/` sono scrivibili dal server web;
4. crea il database e un utente con una password casuale, solo per il sito;
5. compila il file `.env` (leggibile solo da root e dall'utente del sito, `universe-calisthenics`, fin da subito): ambiente, indirizzo, database,
   Argon2id, posta, backup cifrati in `/var/backups/universe-calisthenics` con una password casuale;
6. `composer install`, `npm ci`, `npm run build` con un utente apposito senza privilegi (`universe-build`,
   che non legge il `.env`), poi chiave dell'app, tabelle, contenuti del vecchio sito, primo amministratore,
   cache della configurazione;
7. certificato HTTPS (autofirmato, oppure Let's Encrypt con `--letsencrypt`, che si rinnova da solo),
   configurazione del server web come in [installazione.md](installazione.md), SELinux dove c'è
   (il sito predefinito di nginx o di Apache viene disattivato: il server risponde solo per questo sito);
8. cron ogni minuto per backup, pulizie ed email in coda; porte del sito (80 e 443, o quelle scelte)
   aperte in ufw o firewalld;
9. avvio automatico all'accensione, `php artisan uc:controlla` e una prova della pagina iniziale.

Alla fine scrive l'indirizzo del sito e la password temporanea dell'amministratore (solo sullo schermo e
nel file delle credenziali, non nel registro). I segreti
(password del database, `APP_KEY`, `BACKUP_ARCHIVE_PASSWORD`) sono in `/root/universe-calisthenics-credenziali.txt`,
leggibile solo da root: copiali nel gestore di password della palestra (vedi [backup.md](backup.md)) e
cancella il file. Il registro completo è in `/var/log/universe-calisthenics-installazione.log`.

Senza `--mail-host` le email (link per la password, avvisi dei backup) finiscono solo in
`storage/logs` e `uc:controlla` lo segnala: va bene per una prova, non per il sito vero.

### Accendere, spegnere e avvio automatico

```sh
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh stato
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh ferma
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh avvia
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh avvio-automatico disattiva
sudo /var/www/universe-calisthenics/scripts/linux/servizi.sh avvio-automatico attiva
```

L'avvio automatico è attivo dopo l'installazione (per non attivarlo: `--senza-avvio-automatico`).
Spegnerlo vale per nginx/Apache, PHP-FPM e MariaDB solo se servono soltanto a questo sito; quelli
condivisi con altro restano come sono.

### Comandi del sito

I comandi `php artisan` vanno lanciati nella copia installata, con l'utente del sito. Lo script prepara
un comando che lo fa da solo, da qualsiasi cartella:

```sh
sudo universe-artisan uc:sblocca-admin nome@universecalisthenics.ch   # sblocca un amministratore
sudo universe-artisan uc:crea-admin                                  # crea un amministratore
sudo universe-artisan uc:controlla                                   # controlla la configurazione
```

### Aggiornare

```sh
sudo scripts/linux/aggiorna.sh               # dalla cartella clonata: aggiorna se c'è una versione nuova
sudo scripts/linux/aggiorna.sh --controlla   # dice solo se c'è una versione nuova
```

`aggiorna.sh` fa tutto da solo:

1. scarica le novità con `git fetch`, usando l'utente a cui appartiene la cartella clonata e le sue
   credenziali. Se la versione installata è già l'ultima si ferma lì. Se ci sono file modificati a mano
   nella cartella clonata non tocca niente;
2. fa un backup del database e del codice installato (con `vendor`, la build e il `.env`) in
   `/var/backups/universe-calisthenics-aggiornamenti/DATA`. Tiene le ultime 3 copie, perché ognuna
   pesa qualche centinaio di MB;
3. mette il sito in manutenzione, porta la cartella clonata alla versione nuova (`git merge --ff-only`)
   e rilancia `installa.sh` con le stesse opzioni dell'ultima installazione;
4. riaccende il sito e controlla che la pagina iniziale risponda.

Se un passo non riesce (una migrazione, la build, il server web, la pagina che non risponde), rimette
da solo il codice e il database di prima e riaccende il sito. Le foto e i file caricati (`storage`,
`public/media`) non si toccano mai. La cartella clonata resta alla versione nuova: risolto il problema,
basta rilanciare `aggiorna.sh`.

Le opzioni della prima installazione (porte, dominio, server web) sono salvate in
`/etc/universe-calisthenics.conf`; quelle passate ad `aggiorna.sh` si aggiungono e, se hanno un valore,
prendono il posto di quelle salvate. Le installazioni fatte prima di questo script non le hanno:
`aggiorna.sh` si ferma prima di toccare qualcosa e chiede di ripassarle, per esempio
`sudo scripts/linux/aggiorna.sh --porta-http 8080 --porta-https 8443`, oppure
`--opzioni-predefinite` se la prima volta non ne avevi usate. Anche la configurazione di sistema del sito
(server web, PHP, cron, certificato) entra nel backup e torna com'era se l'aggiornamento non riesce. Se `git fetch` non può usare le
credenziali (per esempio una chiave SSH con passphrase), fai `git pull` a mano e poi
`sudo scripts/linux/aggiorna.sh --senza-scaricare`.

Il repository è privato: per scaricare serve un accesso. Il modo più semplice è un token GitHub (PAT).
Crealo su GitHub in *Settings → Developer settings → Personal access tokens → Fine-grained tokens*, con
accesso solo a questo repository, il permesso *Contents: Read-only* e una scadenza. Poi:

```sh
sudo scripts/linux/aggiorna.sh --token        # chiede il token (non si vede mentre lo incolli)
```

Lo script lo usa solo per scaricare, lo salva in `/root/.config/universe-calisthenics/github-token`
(leggibile solo da root) e lo riusa le volte dopo. Non finisce nella configurazione di git, nella riga
di comando o nei registri. Se manca e il download non riesce, lo script lo chiede da solo. Quando il
token scade se ne crea un altro e si rilancia con `--token`; `--dimentica-token` lo cancella.
`--token-file FILE` lo legge da un file, utile per gli aggiornamenti pianificati: lo script ne salva una
copia sua, quindi dopo il primo uso cancella il file di partenza. Funziona anche se la
cartella è stata clonata con un indirizzo SSH (`git@github.com:...`).

Rilanciare `installa.sh` aggiorna lo stesso, ma senza il backup del codice e senza il ripristino automatico.

## Windows

Serve Windows 10 o 11 a 64 bit, collegato a Internet. Scarica il progetto da GitHub (pulsante *Code*,
*Download ZIP*, poi *Estrai tutto*, oppure `git clone`) e fai doppio clic su `scripts\windows\installa.bat`.
Windows chiede i permessi di amministratore: servono per il Visual C++ Redistributable, il firewall e
l'avvio automatico. Il sito invece gira sempre con l'utente normale: `avvia.bat`, `ferma.bat` e
`stato.bat` non chiedono permessi.

Lo script scarica dai siti ufficiali e confronta ogni file con il checksum SHA pubblicato sullo stesso
sito (per il Visual C++ Redistributable, con la firma digitale di Microsoft):

- PHP 8.3 con le estensioni, Composer, Node 22, MariaDB 11.4 e Caddy (per l'HTTPS);
- tutto finisce nella cartella `.windows` del progetto: niente viene installato nel resto del sistema,
  tranne il Visual C++ Redistributable di Microsoft che serve a PHP e MariaDB.

Poi fa gli stessi passi della versione Linux (database con password casuale, `.env`, dipendenze, build,
tabelle, contenuti, primo amministratore), apre la porta nel firewall di Windows per le reti private,
poi accende il sito con l'utente normale e lo apre nel browser. MariaDB ascolta solo sul computer stesso (porta 3307).

| File | A cosa serve |
| --- | --- |
| `installa.bat` | Installa (rilanciato, aggiorna senza ripristino) |
| `aggiorna.bat` | Scarica la versione nuova con git, fa un backup e aggiorna; se qualcosa va storto rimette la versione di prima. `-Controlla` dice solo se c'è una versione nuova |
| `avvia.bat` / `ferma.bat` | Accende o spegne il sito |
| `stato.bat` | Dice se il sito è acceso, a quale indirizzo e se parte da solo |
| `avvio-automatico.bat attiva` | Il sito parte da solo all'accensione del computer, anche senza accedere a Windows |
| `avvio-automatico.bat disattiva` | Il sito non parte più da solo |

Opzioni di `installa.bat` (da una finestra del Prompt dei comandi nella cartella `scripts\windows`):

```bat
installa.bat -HttpLan
installa.bat -Indirizzo 192.168.1.20 -Porta 8443
installa.bat -AdminEmail nome@universecalisthenics.ch -AdminNome Nome -AdminCognome Cognome
installa.bat -SenzaAvvioAutomatico
```

`aggiorna.bat` funziona come su Linux: controlla con git se c'è una versione nuova, fa un backup del
database e del `.env` in `.windows\backup\aggiornamento-DATA` (tiene le ultime 5 copie), aggiorna con
le stesse scelte dell'installazione (indirizzo, porta, HTTP o HTTPS, avvio automatico) e riaccende il sito.
Se l'aggiornamento non riesce, rimette il codice di prima (`git reset`), il database e il `.env`, e
reinstalla le dipendenze della versione di prima. Servono Git per Windows e il progetto preso con
`git clone`. Senza git: estrai il nuovo ZIP sopra la cartella e lancia `aggiorna.bat -Forza`. Così fa
il backup e aggiorna, ma se qualcosa va storto rimette solo il database: il codice va rimesso a mano.

L'avvio automatico è un'attività pianificata di Windows («Universe Calisthenics») che parte
all'accensione con l'utente che ha installato il sito (senza permessi di amministratore e senza salvarne
la password) e riaccende il sito se un programma si chiude. Se Windows non permette di farla partire
senza accesso (succede con alcuni account di dominio), parte quando quell'utente accede. Su Windows l'ambiente predefinito è
`staging`: è pensato per le prove, non per pubblicare il sito su Internet.

In HTTPS il certificato è creato sul computer da Caddy e non viene aggiunto ai certificati affidabili
di Windows: ogni browser, anche su quel computer, chiede di confermare l'eccezione la prima volta. I segreti sono in
`.windows\credenziali.txt`, i registri in `.windows\log`.

## HTTP senza certificato, per le prove in rete locale

Per provare il sito da telefoni e computer della stessa rete senza occuparsi del certificato:

```sh
sudo scripts/linux/installa.sh --http-lan        # Linux
```

```bat
installa.bat -HttpLan                            :: Windows
```

Il sito risponde su `http://IP-DEL-COMPUTER`. Lo script mette nel `.env` `APP_ENV=staging` e
`ALLOW_HTTP_LAN=true`, e configura il server web senza il passaggio a HTTPS (in Apache con la variabile
`ALLOW_HTTP_LAN=1`, che `public/.htaccess` controlla). Con questa impostazione il cookie di sessione
viaggia anche in HTTP, così l'accesso funziona; tutte le altre protezioni restano uguali.

Il traffico non è cifrato: chi è sulla stessa rete può leggere password e dati. Usalo solo per le prove,
mai su un server raggiungibile da Internet. Per sicurezza:

- `ALLOW_HTTP_LAN` non ha effetto con `APP_ENV=production`: il sito vero resta solo HTTPS;
- gli script rifiutano `--http-lan` insieme a `--ambiente production` (o `-HttpLan` con `-Ambiente production`);
- `php artisan uc:controlla` segnala `ALLOW_HTTP_LAN=true` come «DA CORREGGERE» in produzione e come
  «ATTENZIONE» altrove.

Per tornare a HTTPS basta rilanciare lo script senza `--http-lan` / `-HttpLan`.
