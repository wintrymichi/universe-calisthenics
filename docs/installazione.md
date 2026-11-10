# Installazione sul server

Per installare tutto in automatico (Linux o Windows) vedi [installazione-automatica.md](installazione-automatica.md).
Su un hosting condiviso come Hostpoint, dove non si usa `sudo`, vedi [hosting.md](hosting.md).
Qui sotto i passi a mano, utili su un hosting condiviso o per capire che cosa fanno gli script.

## Cosa serve

- PHP 8.3 con le estensioni `ctype`, `curl`, `dom`, `fileinfo`, `filter`, `gd` (con supporto WebP),
  `mbstring`, `openssl`, `pdo_mysql`, `session`, `sodium`, `tokenizer`, `xml`, `zip`.
  Per le password serve il supporto Argon2id (`php -r "echo PASSWORD_ARGON2ID;"` deve stampare `argon2id`).
- MySQL 8 o MariaDB 10.6 o più recenti, con i programmi `mysqldump` (per i backup) e `mysql` (per il ripristino).
- Composer 2.
- Node 22, solo per compilare CSS e JavaScript. Si può compilare sul proprio computer e caricare la cartella `public/build`.
- Un certificato HTTPS per il dominio (di solito lo dà l'hosting, per esempio Let's Encrypt).
- La possibilità di aggiungere un'operazione pianificata (cron) che parte ogni minuto.

Impostazioni di PHP consigliate:

```ini
upload_max_filesize = 16M
post_max_size = 64M
max_file_uploads = 20
memory_limit = 256M
expose_php = Off
display_errors = Off
```

Una foto o un allegato possono pesare al massimo 15 MB. Quando si carica una foto grande l'app alza
da sola il limite di memoria a 512 MB, se l'hosting lo permette. Se un invio supera `post_max_size`,
il sito mostra la pagina «File troppo grandi».

## La cartella pubblica

Il dominio deve puntare alla cartella `public/` del progetto, mai alla cartella principale:
lì ci sono `.env`, il codice e gli allegati privati. Sugli hosting condivisi di solito si carica il
progetto fuori da `public_html` e si imposta `public/` come cartella del dominio dal pannello dell'hosting.

## Primo avvio

```sh
cd /percorso/universe-calisthenics
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # oppure carica public/build compilata altrove
cp .env.example .env
chmod 600 .env
```

Completa `.env`: `APP_URL`, i dati del database (`DB_…`), della posta (`MAIL_…`) e dei backup
(`BACKUP_…`, vedi [backup.md](backup.md)). Se il sito è dietro un proxy dell'hosting, scrivi in
`TRUSTED_PROXIES` il suo indirizzo IP (mai `*`). Poi:

```sh
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --force
php artisan uc:crea-admin --nome=Nome --cognome=Cognome --email=nome@universecalisthenics.ch
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan uc:controlla
```

- `key:generate` crea `APP_KEY`, la chiave che cifra sessioni, cookie e codici 2FA. Conservane una copia
  fuori dal server (vedi [backup.md](backup.md)): senza, un backup ripristinato non si può usare.
- `db:seed` carica i contenuti del vecchio sito. Si può rilanciare: non sovrascrive quello che è già stato modificato.
- `uc:crea-admin` mostra una volta sola la password temporanea del primo amministratore, valida 7 giorni.
  Al primo accesso su `/accedi` si sceglie la password definitiva e si attiva la 2FA con un'app come
  Google Authenticator, Microsoft Authenticator o 1Password.
- `uc:controlla` deve finire senza voci «DA CORREGGERE». Le voci «ATTENZIONE» vanno lette una per una.

## Operazioni pianificate

Aggiungi nel cron dell'hosting:

```cron
* * * * * cd /percorso/universe-calisthenics && php artisan schedule:run >> /dev/null 2>&1
```

Ogni giorno il cron pulisce i vecchi backup (01:30), fa il backup (02:00), cancella il registro attività
scaduto (03:00) e controlla che l'ultimo backup sia recente (08:00); ogni ora toglie i link per la
password scaduti; ogni minuto spedisce le email per la password rimaste in coda, e ogni notte cancella
quelle bloccate. Senza il cron i backup non partono.

La coda si usa solo dove PHP non può chiudere la risposta prima dell'invio: `mod_php` («Apache 2.0
Handler» alla voce «Server API» di `phpinfo()`) o php-cgi («CGI/FastCGI»). L'app se ne accorge da sola;
su questi hosting, senza il cron, le email per la password non partono. Con PHP-FPM («FPM/FastCGI») e
LiteSpeed la coda resta vuota.

## Permessi dei file

L'utente con cui gira PHP deve poter scrivere solo in `storage/`, `bootstrap/cache/` e `public/media/`.
Il resto del progetto può essere in sola lettura; `.env` leggibile solo dal proprietario (`chmod 600`).

## Apache

Bastano i moduli `mod_rewrite` e `mod_headers`. `public/.htaccess` porta tutto su HTTPS, blocca i file
nascosti (tranne `.well-known`) e mette gli header di sicurezza anche sui file statici;
`public/media/.htaccess` lascia scaricare solo le foto WebP generate dal sito e impedisce di eseguire script.

## nginx

Se l'hosting usa nginx, la configurazione equivalente è questa (adatta percorsi, dominio e socket di PHP-FPM):

```nginx
server {
    listen 80;
    server_name universecalisthenics.ch www.universecalisthenics.ch;
    return 301 https://universecalisthenics.ch$request_uri;
}

server {
    listen 443 ssl http2;
    server_name universecalisthenics.ch;
    root /percorso/universe-calisthenics/public;
    index index.php;
    charset utf-8;
    client_max_body_size 64m;
    server_tokens off;

    # ssl_certificate e ssl_certificate_key: quelli dell'hosting

    location ~ /\.(?!well-known) { deny all; }

    # Solo le foto WebP generate dal sito, mai script.
    location ^~ /media/ {
        location ~ ^/media/[a-z0-9]+/[0-9]+\.webp$ {
            include snippets/universe-calisthenics-header.conf;
            add_header Content-Security-Policy "default-src 'none'; sandbox" always;
            expires 30d;
        }
        return 404;
    }

    location ^~ /build/assets/ {
        include snippets/universe-calisthenics-header.conf;
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        try_files $uri =404;
    }

    location / {
        include snippets/universe-calisthenics-header.conf;
        try_files $uri $uri/ /index.php?$query_string;
    }

    # Si esegue solo index.php.
    location = /index.php {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ \.php$ { return 404; }
}
```

In nginx un blocco `location` che ha i suoi `add_header` perde quelli del blocco `server`: per questo gli
header comuni stanno in un file a parte, incluso nei tre blocchi che servono file statici (non in quello di
`index.php`, dove li manda già l'app: sarebbero doppi). Crea il file
`/etc/nginx/snippets/universe-calisthenics-header.conf`:

```nginx
add_header X-Content-Type-Options "nosniff" always;
add_header X-Frame-Options "DENY" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
```

Gli header di sicurezza delle pagine (compresa la Content-Security-Policy) li aggiunge l'app; quelli
del file qui sopra coprono i file statici.

HSTS vale anche per i sottodomini (`includeSubDomains`): prima di andare online controlla che tutti i
sottodomini usati, per esempio quello della webmail, funzionino in HTTPS.

## Aggiornare il sito

```sh
php artisan backup:run
php artisan down
git pull                                   # oppure carica i file nuovi
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
php artisan uc:controlla
```

## Passaggio dal vecchio sito

1. Prima del passaggio crea nel pannello nuovo i clienti attivi: ognuno riceve una password temporanea
   personale. I dati del vecchio sito non vengono importati in automatico.
2. Fai puntare il dominio al nuovo sito e prova accesso, 2FA, email per la password, caricamento di
   una foto e `php artisan backup:run`.
3. Spegni il vecchio backend (`/api/` del vecchio sito) e cancellane file e database dopo averne tenuto
   una copia. Cambia le credenziali che il vecchio sito conteneva: vedi [legacy/README.md](../legacy/README.md).
