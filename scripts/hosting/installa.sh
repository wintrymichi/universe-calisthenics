#!/usr/bin/env bash
# Prima installazione del sito su un hosting condiviso (per esempio Hostpoint), senza sudo e senza
# Node. Si lancia dalla cartella scaricata con git, fuori dalla cartella web:
#
#   cd ~ && git clone https://github.com/wintrymichi/universe-calisthenics.git
#   cd universe-calisthenics && scripts/hosting/installa.sh
#
# Chiede i dati che mancano (database, email, primo amministratore, cartella del sito) e poi:
# installa le librerie PHP, prende CSS e JavaScript compilati dal ramo «compilato», scrive il .env,
# prepara il database, crea il primo amministratore, collega la cartella del sito in ~/www a public/
# e controlla la configurazione. Alla fine dice che cosa resta da fare nel pannello (cron, PHP).
# Alla prima installazione il sito resta chiuso per manutenzione: i visitatori vedono «Il nuovo
# sito arriva a breve», tu entri da un link segreto per caricare foto e testi, e quando è pronto lo apri
# con scripts/hosting/pubblica.sh --apri. Con --aperto il sito si apre subito.
#
# Ogni dato si può dare anche come opzione, per esempio:
#   --url https://universecalisthenics.ch   --db-host UTENTE.mysql.db.hostpoint.ch
#   --db-nome NOME  --db-utente UTENTE  --db-password PASSWORD
#   --mail-indirizzo info@dominio.ch  --mail-password PASSWORD  --mail-host asmtp.mail.hostpoint.ch
#   --mail-porta 587  --admin-nome NOME  --admin-cognome COGNOME  --admin-email EMAIL
#   --cartella-sito CARTELLA (la cartella del sito del pannello: un nome in ~/www, per esempio
#     universecalisthenics.ch, una sottocartella come universecalisthenics.ch/htdocs o un percorso
#     intero dentro ~/www; «-» per non collegarla)
#   --token (chiede un token GitHub per il repository privato e lo ricorda)
#   --aperto (alla prima installazione apre subito il sito invece di lasciarlo in manutenzione)
# Le password date come opzione restano nella cronologia della shell: meglio lasciarle chiedere.
# Per aggiornare dopo: scripts/hosting/aggiorna.sh. Guida: docs/hosting.md

# shellcheck disable=SC2016 # codice PHP tra apici singoli, apposta
set -Eeuo pipefail
umask 022

SITO="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)"
PHP=${UC_PHP:-php}
COMPOSER=${UC_COMPOSER:-composer}
RAMO_COMPILATO=${UC_RAMO_COMPILATO:-compilato}
CARTELLA_DATI="$HOME/.universe-calisthenics"
FILE_TOKEN="$CARTELLA_DATI/github-token"
FILE_DB="$CARTELLA_DATI/mysql.cnf"
CARTELLA_WEB=${UC_CARTELLA_WEB:-$HOME/www}

if [[ -t 1 ]]; then
    VERDE=$'\e[32m'; GIALLO=$'\e[33m'; ROSSO=$'\e[31m'; GRASSETTO=$'\e[1m'; NORMALE=$'\e[0m'
else
    VERDE=""; GIALLO=""; ROSSO=""; GRASSETTO=""; NORMALE=""
fi
passo() { printf '\n%s==> %s%s\n' "$GRASSETTO" "$*" "$NORMALE"; }
info() { printf '    %s\n' "$*"; }
avviso() { printf '%s    ATTENZIONE: %s%s\n' "$GIALLO" "$*" "$NORMALE"; }
errore() { printf '%sERRORE: %s%s\n' "$ROSSO" "$*" "$NORMALE" >&2; exit 1; }
trap 'printf "%sERRORE: installazione interrotta alla riga %s. Correggi il problema e rilancia lo script: riprende da dove serve.%s\n" "$ROSSO" "$LINENO" "$NORMALE" >&2' ERR

aiuto() { sed -n '2,27p' "$SITO/scripts/hosting/installa.sh" | sed 's/^# \{0,1\}//'; }

URL="" DB_HOST="" DB_NOME="" DB_UTENTE="" DB_PASSWORD=""
MAIL_INDIRIZZO="" MAIL_PASSWORD="" MAIL_HOST="asmtp.mail.hostpoint.ch" MAIL_PORTA="587"
ADMIN_NOME="" ADMIN_COGNOME="" ADMIN_EMAIL="" CARTELLA_SITO="" CHIEDI_TOKEN=no APERTO=no
while [[ $# -gt 0 ]]; do
    case "$1" in
        --token) CHIEDI_TOKEN=si; shift; continue ;;
        --aperto) APERTO=si; shift; continue ;;
        --help|-h|--aiuto) aiuto; exit 0 ;;
    esac
    [[ $# -ge 2 ]] || errore "manca il valore di $1 (vedi --aiuto)"
    case "$1" in
        --url) URL=$2 ;;
        --db-host) DB_HOST=$2 ;;
        --db-nome) DB_NOME=$2 ;;
        --db-utente) DB_UTENTE=$2 ;;
        --db-password) DB_PASSWORD=$2 ;;
        --mail-indirizzo) MAIL_INDIRIZZO=$2 ;;
        --mail-password) MAIL_PASSWORD=$2 ;;
        --mail-host) MAIL_HOST=$2 ;;
        --mail-porta) MAIL_PORTA=$2 ;;
        --admin-nome) ADMIN_NOME=$2 ;;
        --admin-cognome) ADMIN_COGNOME=$2 ;;
        --admin-email) ADMIN_EMAIL=$2 ;;
        --cartella-sito) CARTELLA_SITO=$2 ;;
        *) errore "opzione sconosciuta: $1 (vedi --aiuto)" ;;
    esac
    shift 2
done

# --- Utilità ----------------------------------------------------------------------------------

artisan() { "$PHP" artisan "$@"; }

# Come in aggiorna.sh: Composer con lo stesso PHP del sito, se è un phar.
composer_lancia() {
    local percorso prima
    percorso=$(command -v "$COMPOSER")
    IFS= read -r prima <"$percorso" || true
    if [[ $prima == '#!'*php* ]]; then "$PHP" "$percorso" "$@"; else "$percorso" "$@"; fi
}

# chiedi VARIABILE "Domanda" [predefinito]: solo se la variabile è vuota.
chiedi() {
    local nome=$1 domanda=$2 predefinito=${3:-} risposta
    [[ -z "${!nome}" ]] || return 0
    local opzione=${nome,,}
    [[ -t 0 ]] || errore "manca --${opzione//_/-} (lo script non può chiederlo: non c'è un terminale)"
    while :; do
        if [[ -n "$predefinito" ]]; then
            read -r -p "    $domanda [$predefinito]: " risposta || true
            risposta=${risposta:-$predefinito}
        else
            read -r -p "    $domanda: " risposta || true
        fi
        [[ -n "$risposta" ]] && break
    done
    printf -v "$nome" '%s' "$risposta"
}

chiedi_segreto() {
    local nome=$1 domanda=$2 risposta
    [[ -z "${!nome}" ]] || return 0
    [[ -t 0 ]] || errore "manca la password ($domanda)"
    while :; do
        read -r -s -p "    $domanda (non si vede mentre scrivi): " risposta || true
        printf '\n'
        [[ -n "$risposta" ]] && break
    done
    printf -v "$nome" '%s' "$risposta"
}

casuale() { "$PHP" -r 'echo bin2hex(random_bytes($argv[1] / 2));' "${1:-40}"; }

env_leggi() {
    local valore
    valore=$(sed -n "s/^$1=//p" .env | tail -n 1)
    valore=${valore%$'\r'}
    if [[ ${#valore} -ge 2 && $valore == \"*\" ]]; then
        # Tra virgolette doppie (come le scrive installa.sh): si tolgono gli escape \\ \" \$.
        valore=${valore:1:${#valore}-2}
        valore=${valore//\\\\/$'\x01'}; valore=${valore//\\\"/\"}; valore=${valore//\\\$/\$}
        valore=${valore//$'\x01'/\\}
    elif [[ ${#valore} -ge 2 && $valore == \'*\' ]]; then
        valore=${valore:1:${#valore}-2}
    fi
    printf '%s' "$valore"
}

# Scrive (o aggiunge) un valore nel .env, come scripts/linux/installa.sh. Il valore passa per una
# variabile d'ambiente, non per la riga di comando.
env_scrivi() {
    local chiave=$1 valore=$2 riga
    if [[ -z "$valore" ]]; then
        riga="${chiave}="
    elif [[ "$valore" =~ ^[A-Za-z0-9_./:@,+-]+$ ]]; then
        riga="${chiave}=${valore}"
    elif [[ "$valore" != *"'"* ]]; then
        riga="${chiave}='${valore}'"
    else
        valore=${valore//\\/\\\\}; valore=${valore//\"/\\\"}; valore=${valore//\$/\\\$}
        riga="${chiave}=\"${valore}\""
    fi
    CHIAVE="$chiave" RIGA="$riga" "$PHP" -r '
        $chiave = getenv("CHIAVE");
        $riga = getenv("RIGA");
        $righe = file(".env", FILE_IGNORE_NEW_LINES);
        $trovata = false;
        foreach ($righe as $i => $r) {
            if (str_starts_with($r, $chiave."=")) { $righe[$i] = $riga; $trovata = true; }
        }
        if (! $trovata) { $righe[] = $riga; }
        file_put_contents(".env", implode("\n", $righe)."\n");
    '
}

# Token GitHub come in aggiorna.sh: un'intestazione HTTP data per variabili d'ambiente.
TOKEN=""
git_remoto() {
    if [[ -z "$TOKEN" ]]; then GIT_TERMINAL_PROMPT=0 git "$@"; return; fi
    local base64
    base64=$(printf 'x-access-token:%s' "$TOKEN" | "$PHP" -r 'echo base64_encode(stream_get_contents(STDIN));')
    (
        export GIT_TERMINAL_PROMPT=0 GIT_CONFIG_COUNT=3
        export GIT_CONFIG_KEY_0=http.https://github.com/.extraHeader
        export GIT_CONFIG_VALUE_0="Authorization: Basic $base64"
        export GIT_CONFIG_KEY_1=url.https://github.com/.insteadOf GIT_CONFIG_VALUE_1=git@github.com:
        export GIT_CONFIG_KEY_2=url.https://github.com/.insteadOf GIT_CONFIG_VALUE_2=ssh://git@github.com/
        git "$@"
    )
}
chiedi_token() {
    [[ -t 0 ]] || return 1
    printf '    Il repository è privato: incolla un token GitHub (PAT) con accesso in lettura al repository\n'
    printf '    (non si vede mentre lo scrivi; Invio vuoto per annullare): '
    IFS= read -rs TOKEN || true
    printf '\n'
    TOKEN=${TOKEN//[[:space:]]/}
    [[ -n "$TOKEN" ]]
}
salva_token() {
    (umask 077 && printf '%s\n' "$TOKEN" >"$FILE_TOKEN")
    info "token salvato in $FILE_TOKEN: aggiorna.sh lo userà da solo"
}

scrivi_file_db() {
    local chiave valore
    (
        umask 077
        printf '[client]\n' >"$FILE_DB"
        for chiave in host:DB_HOST port:DB_PORT user:DB_USERNAME password:DB_PASSWORD; do
            valore=$(env_leggi "${chiave#*:}")
            valore=${valore//\\/\\\\}; valore=${valore//\"/\\\"}
            [[ -z "$valore" ]] || printf '%s="%s"\n' "${chiave%%:*}" "$valore" >>"$FILE_DB"
        done
    )
}

# --- Controlli --------------------------------------------------------------------------------

printf '\n%sUniverse Calisthenics: installazione su hosting condiviso%s\n' "$GRASSETTO" "$NORMALE"
passo "Controlli"

[[ $(id -u) -ne 0 ]] || errore "su un hosting condiviso lo script si lancia senza sudo; su un server tuo usa scripts/linux/installa.sh"
cd "$SITO"
[[ -f artisan && -d .git ]] || errore "$SITO non è una copia git del sito"
case "$SITO/" in
    "$CARTELLA_WEB"/*) errore "il sito è dentro $CARTELLA_WEB: spostalo fuori (per esempio in ~/universe-calisthenics), così .env non si può aprire dal web" ;;
esac
(umask 077 && mkdir -p "$CARTELLA_DATI")
chmod 700 "$CARTELLA_DATI"

for programma in git "$PHP" "$COMPOSER" mysql mysqldump; do
    command -v "$programma" >/dev/null || errore "manca il programma $programma"
done
"$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' || errore "serve PHP 8.3 o più recente (ora: $("$PHP" -r 'echo PHP_VERSION;'))"
mancanti=$("$PHP" -r '$m = []; foreach (["ctype","curl","dom","fileinfo","filter","gd","mbstring","openssl","pdo_mysql","session","sodium","tokenizer","xml","zip"] as $e) { if (! extension_loaded($e)) { $m[] = $e; } } echo implode(" ", $m);')
[[ -z "$mancanti" ]] || errore "a PHP mancano le estensioni: $mancanti"
info "PHP $("$PHP" -r 'echo PHP_VERSION;'), estensioni ok"
if "$PHP" -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'; then HASH_DRIVER=argon2id; else HASH_DRIVER=bcrypt; fi
info "password dei clienti: $HASH_DRIVER"

GIA_INSTALLATO=no
if [[ -f .env ]] && [[ -n "$(env_leggi APP_KEY)" ]]; then
    GIA_INSTALLATO=si
    info "il .env c'è già: tengo i valori che contiene e completo solo quello che manca"
fi

# --- CSS e JavaScript compilati ---------------------------------------------------------------

passo "Codice, librerie PHP, CSS e JavaScript"

# Resti di un'esecuzione interrotta mentre si sostituiva public/build.
rm -rf "$SITO"/public/.build-nuova.*
RAMO=$(git symbolic-ref --quiet --short HEAD) || errore "in $SITO non c'è un ramo attivo"
REMOTO=$(git config --get "branch.$RAMO.remote" || true)
[[ -n "$REMOTO" ]] || errore "il ramo $RAMO non segue un ramo remoto"
if [[ $CHIEDI_TOKEN == si ]]; then
    chiedi_token || errore "nessun token inserito"
elif [[ -r "$FILE_TOKEN" ]]; then
    TOKEN=$(tr -d '[:space:]' <"$FILE_TOKEN")
fi
scarica() { git_remoto fetch --quiet "$REMOTO" "+refs/heads/$RAMO_COMPILATO:refs/remotes/$REMOTO/$RAMO_COMPILATO"; }
if scarica; then
    [[ $CHIEDI_TOKEN == no ]] || salva_token
elif [[ -z "$TOKEN" ]] && chiedi_token && scarica; then
    salva_token
else
    errore "non riesco a scaricare il ramo $RAMO_COMPILATO da GitHub: controlla il token (permesso Contents: Read-only) e rilancia con --token"
fi
COMPILATO="refs/remotes/$REMOTO/$RAMO_COMPILATO"
[[ "$(git show "$COMPILATO:COMMIT" 2>/dev/null | tr -d '[:space:]')" == "$(git rev-parse HEAD)" ]] \
    || errore "CSS e JavaScript di questa versione non sono ancora pronti su GitHub (ramo $RAMO_COMPILATO): fai git pull, aspetta un paio di minuti e rilancia"

composer_lancia install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
rm -f bootstrap/cache/*.php
info "librerie PHP installate"

nuova_build=$(mktemp -d "$SITO/public/.build-nuova.XXXXXX")
git archive "$COMPILATO" | tar -xf - -C "$nuova_build"
rm -f "$nuova_build/COMMIT"
[[ -f "$nuova_build/manifest.json" ]] || errore "nel ramo $RAMO_COMPILATO manca manifest.json"
chmod -R u+rwX,go+rX "$nuova_build"
chmod 755 "$nuova_build"
rm -rf public/build
mv "$nuova_build" public/build
info "CSS e JavaScript a posto"

# --- Configurazione ---------------------------------------------------------------------------

passo "Configurazione (.env)"

if [[ ! -f .env ]]; then
    (umask 077 && cp .env.example .env)
fi
chmod 600 .env

UTENTE_HOSTING=$(id -un)
[[ -n "$URL" || $GIA_INSTALLATO == no ]] || URL=$(env_leggi APP_URL)
chiedi URL "Indirizzo del sito" "https://universecalisthenics.ch"
[[ "$URL" == https://* ]] || avviso "l'indirizzo non inizia con https://: il sito lo richiede (APP_URL)"
URL=${URL%/}

if [[ $GIA_INSTALLATO == no || -z "$(env_leggi DB_USERNAME)" ]]; then
    info "Database (Control Panel → «Databases»):"
    # Il server si scrive sempre (nessun valore dato per scontato): il pannello lo mostra accanto al
    # database. Su Hostpoint di solito è UTENTE.mysql.db.hostpoint.ch.
    info "Il server lo trovi nel pannello accanto al database (su Hostpoint di solito $UTENTE_HOSTING.mysql.db.hostpoint.ch)"
    chiedi DB_HOST "Server del database"
    chiedi DB_NOME "Nome del database"
    chiedi DB_UTENTE "Utente del database"
    chiedi_segreto DB_PASSWORD "Password dell'utente del database"
    env_scrivi DB_CONNECTION mysql
    env_scrivi DB_HOST "$DB_HOST"
    env_scrivi DB_PORT 3306
    env_scrivi DB_DATABASE "$DB_NOME"
    env_scrivi DB_USERNAME "$DB_UTENTE"
    env_scrivi DB_PASSWORD "$DB_PASSWORD"
fi
scrivi_file_db
mysql --defaults-extra-file="$FILE_DB" -e 'SELECT 1' "$(env_leggi DB_DATABASE)" >/dev/null 2>&1 \
    || errore "non riesco a collegarmi al database con i dati del .env: controlla server, nome, utente e password (nel .env o rilanciando lo script dopo averli corretti)"
info "database raggiungibile"

if [[ $GIA_INSTALLATO == no || -z "$(env_leggi MAIL_USERNAME)" ]]; then
    info "Email con cui il sito spedisce (una casella del dominio su Hostpoint):"
    dominio=${URL#*://}; dominio=${dominio%%/*}; dominio=${dominio#www.}
    chiedi MAIL_INDIRIZZO "Indirizzo email" "info@$dominio"
    chiedi_segreto MAIL_PASSWORD "Password della casella"
    env_scrivi MAIL_MAILER smtp
    if [[ "$MAIL_PORTA" == 465 ]]; then env_scrivi MAIL_SCHEME smtps; else env_scrivi MAIL_SCHEME smtp; fi
    env_scrivi MAIL_HOST "$MAIL_HOST"
    env_scrivi MAIL_PORT "$MAIL_PORTA"
    env_scrivi MAIL_USERNAME "$MAIL_INDIRIZZO"
    env_scrivi MAIL_PASSWORD "$MAIL_PASSWORD"
    env_scrivi MAIL_FROM_ADDRESS "$MAIL_INDIRIZZO"
fi

env_scrivi APP_ENV production
env_scrivi APP_DEBUG false
env_scrivi APP_URL "$URL"
env_scrivi SESSION_SECURE_COOKIE true
env_scrivi ALLOW_HTTP_LAN false
env_scrivi HASH_DRIVER "$HASH_DRIVER"
CARTELLA_BACKUP="$HOME/backup-sito"
(umask 077 && mkdir -p "$CARTELLA_BACKUP")
chmod 700 "$CARTELLA_BACKUP"
[[ -n "$(env_leggi BACKUP_LOCAL_PATH)" ]] || env_scrivi BACKUP_LOCAL_PATH "$CARTELLA_BACKUP"
[[ -n "$(env_leggi BACKUP_ARCHIVE_PASSWORD)" ]] || env_scrivi BACKUP_ARCHIVE_PASSWORD "$(casuale 40)"
info ".env scritto (leggibile solo dal tuo utente)"

# --- Database e amministratore ----------------------------------------------------------------

passo "Database"

artisan package:discover >/dev/null
[[ -n "$(env_leggi APP_KEY)" ]] || artisan key:generate --force
artisan migrate --force
artisan db:seed --force
AMMINISTRATORI=$(mysql --defaults-extra-file="$FILE_DB" -N -e "SELECT COUNT(*) FROM users WHERE role = 'admin'" "$(env_leggi DB_DATABASE)")
if [[ "$AMMINISTRATORI" == 0 ]]; then
    passo "Primo amministratore del pannello"
    chiedi ADMIN_NOME "Nome"
    chiedi ADMIN_COGNOME "Cognome"
    chiedi ADMIN_EMAIL "Email"
    [[ -n "$(env_leggi BACKUP_NOTIFICATION_EMAIL)" ]] || env_scrivi BACKUP_NOTIFICATION_EMAIL "$ADMIN_EMAIL"
    # Mostra una volta sola la password temporanea: non finisce in nessun file.
    artisan uc:crea-admin --nome="$ADMIN_NOME" --cognome="$ADMIN_COGNOME" --email="$ADMIN_EMAIL"
else
    info "c'è già un amministratore: non ne creo un altro"
fi

artisan view:clear >/dev/null
artisan config:cache >/dev/null
artisan route:cache >/dev/null
artisan view:cache >/dev/null

# --- Manutenzione fino all'apertura ----------------------------------------------------------

# Prima di collegare la cartella del sito: così i visitatori non vedono mai il sito ancora vuoto.
# Si rilancia senza problemi: se il sito è già chiuso resta chiuso con lo stesso link.
# «Già pubblicato» = una cartella del sito punta già a public/ (anche se un'esecuzione di prima si è
# fermata dopo aver scritto il .env, finché il sito non è collegato non l'ha visto nessuno).
collegata() { [[ -L "$1" && "$(cd "$1" 2>/dev/null && pwd -P)" == "$SITO/public" ]]; }
# Cerca il collegamento: la cartella ricordata, poi ~/www/<sito> e ~/www/<sito>/<sottocartella>
# (su Hostpoint per esempio ~/www/universecalisthenics.ch/htdocs).
FILE_CARTELLA_SITO="$CARTELLA_DATI/cartella-sito"
CARTELLA_COLLEGATA=""
for voce in "$(cat "$FILE_CARTELLA_SITO" 2>/dev/null || true)" "$CARTELLA_WEB"/* "$CARTELLA_WEB"/*/*; do
    if [[ -n "$voce" ]] && collegata "$voce"; then CARTELLA_COLLEGATA=$voce; break; fi
done
GIA_PUBBLICATO=no
[[ -z "$CARTELLA_COLLEGATA" ]] || GIA_PUBBLICATO=si
if [[ $GIA_PUBBLICATO == no && $APERTO == no && ! -f storage/framework/down ]]; then
    passo "Sito chiuso per manutenzione finché non lo apri tu"
    # Con questo file la pagina di attesa dice «Il nuovo sito arriva a breve» (errors/503.blade.php).
    touch storage/framework/apertura
    artisan down --secret="$(casuale 32)" --retry=60 >/dev/null
    info "i visitatori vedono «Il nuovo sito arriva a breve»; il link per entrare è alla fine"
fi

# --- Cartella del sito (document root) --------------------------------------------------------

passo "Cartella del sito"

# Da quello che si scrive al percorso vero: «universecalisthenics.ch» → ~/www/universecalisthenics.ch;
# «universecalisthenics.ch/htdocs» → ~/www/universecalisthenics.ch/htdocs; «~/…» e «/…» come sono
# (se «/www/…» non esiste si prova dentro la cartella di casa, come mostra il pannello).
percorso_sito() {
    local scritto=${1%/}
    case "$scritto" in
        \~) printf '%s' "$HOME" ;;
        \~/*) printf '%s' "$HOME/${scritto#\~/}" ;;
        /*) if [[ -d "$(dirname "$scritto")" || ! -d "$HOME$(dirname "$scritto")" ]]; then printf '%s' "$scritto"
            else printf '%s' "$HOME$scritto"; fi ;;
        *) printf '%s' "$CARTELLA_WEB/$scritto" ;;
    esac
}

if [[ -z "$CARTELLA_SITO" && -n "$CARTELLA_COLLEGATA" ]]; then
    CARTELLA_SITO=$CARTELLA_COLLEGATA
fi
if [[ -z "$CARTELLA_SITO" && -t 0 ]]; then
    printf '    Cartella del sito che il pannello mostra in «Websites» (la «document root»):\n'
    printf '    un nome in %s (per esempio universecalisthenics.ch), una sottocartella\n' "$CARTELLA_WEB"
    printf '    (per esempio universecalisthenics.ch/htdocs) o un percorso intero dentro %s.\n' "$CARTELLA_WEB"
    read -r -p "    Cartella del sito (Invio per saltare): " CARTELLA_SITO || true
fi
if [[ -z "$CARTELLA_SITO" || "$CARTELLA_SITO" == - ]]; then
    avviso "cartella del sito non collegata: fallo a mano (docs/hosting.md)"
else
    destinazione=$(percorso_sito "$CARTELLA_SITO")
    case "/${destinazione#/}/" in
        */./*|*/../*|*/.[!/]*) errore "la cartella del sito non deve contenere parti che iniziano con un punto: $destinazione" ;;
    esac
    # Solo una cartella dentro ~/www (mai ~/www stessa, la cartella di casa o una che contiene il
    # progetto): quella che c'è viene spostata, e spostare ~/www manderebbe offline tutti i siti.
    case "$destinazione" in
        "$CARTELLA_WEB"/?*) ;;
        *) errore "la cartella del sito deve stare dentro $CARTELLA_WEB (per esempio $CARTELLA_WEB/universecalisthenics.ch/htdocs), non: $destinazione" ;;
    esac
    case "$destinazione/" in
        "$SITO"/*) errore "la cartella del sito non può stare dentro il progetto: $destinazione" ;;
    esac
    case "$SITO/" in
        "$destinazione"/*) errore "la cartella del sito non può contenere il progetto: $destinazione" ;;
    esac
    [[ -d "$(dirname "$destinazione")" ]] \
        || errore "$(dirname "$destinazione") non esiste: controlla la cartella del sito nel pannello («Websites») e rilancia con --cartella-sito"
    if collegata "$destinazione"; then
        info "$destinazione è già collegata a $SITO/public"
    else
        if [[ -e "$destinazione" || -L "$destinazione" ]]; then
            riserva="$destinazione-prima"
            [[ ! -e "$riserva" ]] || riserva="$destinazione-prima-$(date +%Y%m%d%H%M%S)"
            mv "$destinazione" "$riserva"
            info "la cartella di prima è ora $riserva (non è più online; puoi cancellarla quando il sito funziona)"
        fi
        ln -s "$SITO/public" "$destinazione"
        info "$destinazione → $SITO/public"
    fi
    printf '%s\n' "$destinazione" >"$FILE_CARTELLA_SITO"
fi

# --- Controllo e passi che restano ------------------------------------------------------------

# Lanciato da pubblica.sh il controllo lo fa lui, dopo i suoi.
if [[ -z "${UC_DA_PUBBLICA:-}" ]]; then
    passo "Controllo della configurazione (php artisan uc:controlla)"
    artisan uc:controlla || avviso "ci sono voci DA CORREGGERE: leggile qui sopra"
fi
trap - ERR

if [[ -n "${UC_DA_PUBBLICA:-}" ]]; then
    # Lanciato da pubblica.sh, che dopo controlla tutto e dice lui che cosa resta da fare.
    printf '\n%sInstallazione completata.%s La password temporanea è qui sopra: copiala adesso.\n' "$VERDE" "$NORMALE"
    exit 0
fi
printf '\n%sInstallazione completata.%s Restano tre cose da fare nel Control Panel di Hostpoint:\n\n' "$VERDE" "$NORMALE"
printf '  1. «Advanced» → «Cronjob Manager»: nuovo cronjob ogni minuto (o ogni 5) con il comando\n'
printf '       cd %s && %s artisan schedule:run >/dev/null 2>&1\n' "$SITO" "$(command -v "$PHP")"
printf '  2. «Websites» → il sito → «Web settings»: versione PHP «Default»; nella scheda «PHP Settings»\n'
printf '       upload_max_filesize=16M, post_max_size=64M, memory_limit=256M, max_file_uploads=20\n'
printf '  3. Salva nel gestore di password APP_KEY e BACKUP_ARCHIVE_PASSWORD. Per vederli:\n'
printf '       grep -E "^(APP_KEY|BACKUP_ARCHIVE_PASSWORD)=" %s/.env\n\n' "$SITO"
if [[ -f storage/framework/down ]]; then
    SEGRETO=$("$PHP" -r '$d = json_decode((string) file_get_contents("storage/framework/down"), true); echo is_array($d) ? ($d["secret"] ?? "") : "";')
    printf '%sIl sito è chiuso per manutenzione.%s Per entrare tu (vale 12 ore sul browser, poi riapri il link):\n' "$GIALLO" "$NORMALE"
    printf '       %s/%s\n' "$URL" "$SEGRETO"
    printf '  Da lì vai su %s/accedi, entra con la password temporanea mostrata qui sopra e carica le foto.\n' "$URL"
    printf '  Quando è tutto pronto apri il sito a tutti:  %s/scripts/hosting/pubblica.sh --apri\n\n' "$SITO"
else
    printf 'Poi apri %s/accedi ed entra con la password temporanea mostrata qui sopra.\n' "$URL"
fi
printf 'Per aggiornare il sito in futuro: %s/scripts/hosting/aggiorna.sh\n' "$SITO"
