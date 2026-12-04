#!/usr/bin/env bash
# Aggiorna il sito su un hosting condiviso (per esempio Hostpoint), dove non si è amministratori e
# Node non c'è. Si lancia senza sudo dalla cartella del sito scaricata con git:
#
#   scripts/hosting/aggiorna.sh               aggiorna, se c'è una versione nuova
#   scripts/hosting/aggiorna.sh --controlla   dice solo se c'è una versione nuova
#   scripts/hosting/aggiorna.sh --forza       rifà l'aggiornamento anche senza novità
#   scripts/hosting/aggiorna.sh --token       chiede un token GitHub (PAT) per il repository privato
#                                             e lo ricorda per le volte dopo
#   scripts/hosting/aggiorna.sh --dimentica-token   cancella il token salvato
#
# Che cosa fa: scarica le novità con git, mette il sito in manutenzione, salva il database e le
# cartelle che git non contiene (vendor, public/build, .env), installa le librerie PHP con Composer,
# prende CSS e JavaScript già compilati dal ramo «compilato» del repository (li prepara GitHub),
# aggiorna il database, riaccende il sito e lo prova. Se qualcosa va storto rimette la versione di
# prima (codice e database) e riaccende il sito. Se il sito era già chiuso per manutenzione (per
# esempio dopo la prima installazione, finché non si caricano le foto) resta chiuso, con lo stesso
# link per entrare. Guida: docs/hosting.md
#
# Variabili facoltative: UC_PHP (programma php, predefinito «php»), UC_COMPOSER (predefinito
# «composer»), UC_RAMO_COMPILATO (predefinito «compilato»).

set -Eeuo pipefail
umask 022

# git cambia anche questo file mentre gira, e bash lo legge a pezzi: si lavora su una copia.
if [[ -z "${UC_AGGIORNA_COPIA:-}" ]]; then
    copia=$(mktemp "${TMPDIR:-/tmp}/uc-aggiorna.XXXXXX")
    cp "${BASH_SOURCE[0]}" "$copia"
    UC_AGGIORNA_COPIA=$copia UC_SORGENTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)" exec bash "$copia" "$@"
fi
SITO=$UC_SORGENTE
rm -f "$UC_AGGIORNA_COPIA"

PHP=${UC_PHP:-php}
COMPOSER=${UC_COMPOSER:-composer}
RAMO_COMPILATO=${UC_RAMO_COMPILATO:-compilato}
CARTELLA_DATI="$HOME/.universe-calisthenics"
CARTELLA_COPIE="$CARTELLA_DATI/aggiornamenti"
COPIE_DA_TENERE=3
FILE_TOKEN="$CARTELLA_DATI/github-token"
LOG="$CARTELLA_DATI/aggiornamento.log"

if [[ -t 1 ]]; then
    VERDE=$'\e[32m'; GIALLO=$'\e[33m'; ROSSO=$'\e[31m'; GRASSETTO=$'\e[1m'; NORMALE=$'\e[0m'
else
    VERDE=""; GIALLO=""; ROSSO=""; GRASSETTO=""; NORMALE=""
fi
passo() { printf '\n%s==> %s%s\n' "$GRASSETTO" "$*" "$NORMALE"; }
info() { printf '    %s\n' "$*"; }
avviso() { printf '%s    ATTENZIONE: %s%s\n' "$GIALLO" "$*" "$NORMALE"; }
errore() { printf '%sERRORE: %s%s\n' "$ROSSO" "$*" "$NORMALE" >&2; exit 1; }

aiuto() { sed -n '2,22p' "$SITO/scripts/hosting/aggiorna.sh" | sed 's/^# \{0,1\}//'; }

CONTROLLA=no
FORZA=no
CHIEDI_TOKEN=no
DIMENTICA_TOKEN=no
while [[ $# -gt 0 ]]; do
    case "$1" in
        --controlla) CONTROLLA=si ;;
        --forza) FORZA=si ;;
        --token) CHIEDI_TOKEN=si ;;
        --dimentica-token) DIMENTICA_TOKEN=si ;;
        --help|-h|--aiuto) aiuto; exit 0 ;;
        *) errore "opzione sconosciuta: $1 (vedi --aiuto)" ;;
    esac
    shift
done

[[ $(id -u) -ne 0 ]] || errore "su un hosting condiviso lo script si lancia senza sudo; su un server tuo usa scripts/linux/aggiorna.sh"
(umask 077 && mkdir -p "$CARTELLA_COPIE")
chmod 700 "$CARTELLA_DATI" "$CARTELLA_COPIE"
if [[ $DIMENTICA_TOKEN == si ]]; then
    rm -f "$FILE_TOKEN"
    info "token GitHub cancellato"
    exit 0
fi

cd "$SITO"
[[ -f artisan && -d .git ]] || errore "$SITO non è una copia git del sito"
[[ -f .env ]] || errore "manca il file .env: prima fai l'installazione (docs/hosting.md)"
command -v git >/dev/null || errore "manca git"
command -v "$PHP" >/dev/null || errore "manca php ($PHP)"
command -v "$COMPOSER" >/dev/null || errore "manca composer ($COMPOSER)"

(umask 077 && touch "$LOG")
exec > >(tee -a "$LOG") 2>&1
printf '\n%sUniverse Calisthenics: aggiornamento del %s%s\n' "$GRASSETTO" "$(date '+%d.%m.%Y %H:%M')" "$NORMALE"

# --- Utilità ----------------------------------------------------------------------------------

artisan() { "$PHP" artisan "$@"; }

# Composer gira con lo stesso PHP del sito (UC_PHP), e così anche gli script artisan che lancia.
# Se il comando composer è uno script di shell (alcuni hosting ne hanno uno per versione di PHP),
# si lancia così com'è: sceglie già lui il PHP.
composer_lancia() {
    local php=$1 percorso prima
    shift
    percorso=$(command -v "$COMPOSER")
    IFS= read -r prima <"$percorso" || true
    if [[ $prima == '#!'*php* ]]; then "$php" "$percorso" "$@"; else "$percorso" "$@"; fi
}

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

# Con un token, i comandi che parlano con GitHub lo passano in un'intestazione HTTP data per
# variabili d'ambiente: non finisce nella configurazione del repository, nella riga di comando o nei
# registri. Senza token git usa le sue credenziali (per esempio una chiave SSH).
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
    info "token salvato in $FILE_TOKEN (lo legge solo il tuo utente; si toglie con --dimentica-token)"
}

# Credenziali del database in un file leggibile solo da te: la password non compare nella riga di
# comando (che sugli hosting condivisi altri utenti possono vedere).
DB_NOME=""
FILE_DB="$CARTELLA_DATI/mysql.cnf"
prepara_db() {
    DB_NOME=$(env_leggi DB_DATABASE)
    [[ -n "$DB_NOME" ]] || errore "nel .env manca DB_DATABASE"
    command -v mysqldump >/dev/null || errore "manca mysqldump"
    command -v mysql >/dev/null || errore "manca mysql"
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
db() { mysql --defaults-extra-file="$FILE_DB" "$@"; }

# Il sito era già chiuso per manutenzione (php artisan down, per esempio dalla prima installazione)?
# Allora resta chiuso: l'aggiornamento non lo riapre e non cambia il link segreto per entrare.
GIA_CHIUSO=no
[[ ! -f storage/framework/down ]] || GIA_CHIUSO=si
riaccendi() {
    if [[ $GIA_CHIUSO == si ]]; then return 0; fi
    artisan up >/dev/null 2>&1
}

# Il codice segreto per entrare nel sito chiuso (php artisan down --secret), se c'è.
segreto_manutenzione() {
    [[ -f storage/framework/down ]] || return 0
    # shellcheck disable=SC2016 # codice PHP tra apici singoli, apposta
    "$PHP" -r '$d = json_decode((string) file_get_contents("storage/framework/down"), true); echo is_array($d) ? ($d["secret"] ?? "") : "";'
}

# La pagina /up del sito (risponde 200 quando l'app parte). 000 = l'indirizzo non si raggiunge da
# qui (per esempio il dominio non punta ancora all'hosting): non è un errore del sito. Con il sito
# chiuso per manutenzione si entra prima dal link segreto, come farebbe il browser.
prova_sito() {
    local url codice=000 segreto biscotti=""
    url=$(env_leggi APP_URL)
    url=${url%/}
    if [[ -z "$url" ]] || ! command -v curl >/dev/null; then printf 'non provato'; return; fi
    segreto=$(segreto_manutenzione)
    if [[ -n "$segreto" ]]; then
        biscotti=$(mktemp "${TMPDIR:-/tmp}/uc-biscotti.XXXXXX")
    fi
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        if [[ -n "$biscotti" ]]; then
            curl -s -o /dev/null --max-time 20 -c "$biscotti" "$url/$segreto" || true
            codice=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 -b "$biscotti" "$url/up" || true)
        else
            codice=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$url/up" || true)
        fi
        [[ "$codice" == 200 || "$codice" == 000 ]] && break
        sleep 2
    done
    [[ -z "$biscotti" ]] || rm -f "$biscotti"
    printf '%s' "$codice"
}

# --- Versione nuova ---------------------------------------------------------------------------

passo "Versione nuova"

if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    git status --short --untracked-files=no
    errore "in $SITO ci sono file modificati a mano (elencati qui sopra): salvali o annullali e rilancia"
fi
RAMO=$(git symbolic-ref --quiet --short HEAD) || errore "in $SITO non c'è un ramo attivo (git checkout del ramo e rilancia)"
REMOTO=$(git config --get "branch.$RAMO.remote" || true)
[[ -n "$REMOTO" ]] || errore "il ramo $RAMO non segue un ramo remoto: imposta git branch --set-upstream-to"
PRIMA=$(git rev-parse HEAD)

if [[ $CHIEDI_TOKEN == si ]]; then
    chiedi_token || errore "nessun token inserito"
elif [[ -r "$FILE_TOKEN" ]]; then
    TOKEN=$(tr -d '[:space:]' <"$FILE_TOKEN")
fi
# Insieme al ramo del sito si scarica il ramo con CSS e JavaScript compilati.
scarica() { git_remoto fetch --quiet "$REMOTO" "+refs/heads/$RAMO_COMPILATO:refs/remotes/$REMOTO/$RAMO_COMPILATO" "+refs/heads/$RAMO:refs/remotes/$REMOTO/$RAMO"; }
if scarica; then
    [[ $CHIEDI_TOKEN == no ]] || salva_token
elif [[ -n "$TOKEN" ]]; then
    errore "git fetch non riuscito con il token GitHub: controlla che non sia scaduto, che dia accesso in lettura (Contents) al repository e che su GitHub esista il ramo $RAMO_COMPILATO, poi rilancia con --token"
elif chiedi_token && scarica; then
    salva_token
else
    errore "non riesco a scaricare le novità: se il repository è privato rilancia con --token, altrimenti controlla la rete"
fi
NUOVA=$(git rev-parse "refs/remotes/$REMOTO/$RAMO")
git merge-base --is-ancestor "$PRIMA" "$NUOVA" \
    || errore "il ramo $RAMO ha commit che GitHub non ha: sistemalo a mano (git status) e rilancia"

info "installata:  $(git log -1 --format='%h %cd %s' --date=format:'%d.%m.%Y' "$PRIMA")"
info "disponibile: $(git log -1 --format='%h %cd %s' --date=format:'%d.%m.%Y' "$NUOVA")"
if [[ "$PRIMA" == "$NUOVA" && $FORZA == no ]]; then
    printf '\n%sIl sito è già all'"'"'ultima versione.%s\n' "$VERDE" "$NORMALE"
    exit 0
fi
if [[ "$PRIMA" != "$NUOVA" ]]; then
    info "novità:"
    git log -n 30 --format='      %h %s' "$PRIMA..$NUOVA"
fi

COMPILATO="refs/remotes/$REMOTO/$RAMO_COMPILATO"
COMPILATO_DA=$(git show "$COMPILATO:COMMIT" 2>/dev/null | tr -d '[:space:]' || true)
if [[ "$COMPILATO_DA" != "$NUOVA" ]]; then
    errore "CSS e JavaScript della versione nuova non sono ancora pronti su GitHub (ramo $RAMO_COMPILATO). Di solito bastano un paio di minuti dopo la modifica: riprova più tardi. Non ho cambiato niente."
fi
if [[ $CONTROLLA == si ]]; then
    printf '\n%sC'"'"'è una versione nuova: per installarla  %s/scripts/hosting/aggiorna.sh%s\n' "$VERDE" "$SITO" "$NORMALE"
    exit 0
fi

# --- Backup -----------------------------------------------------------------------------------

passo "Backup prima dell'aggiornamento"

prepara_db
COPIA="$CARTELLA_COPIE/$(date +%Y%m%d-%H%M%S)"
(umask 077 && mkdir -p "$COPIA")

# In manutenzione prima del backup: così niente cambia nel database tra il backup e l'aggiornamento.
if [[ $GIA_CHIUSO == si ]]; then
    info "il sito è già chiuso per manutenzione: resta chiuso anche dopo l'aggiornamento"
elif rm -f storage/framework/apertura && artisan down --retry=60 >/dev/null 2>&1; then
    info "sito in manutenzione"
else
    avviso "non riesco a mettere il sito in manutenzione: aggiorno lo stesso"
fi
# Se il backup non riesce si riaccende il sito senza aver cambiato niente.
trap 'riaccendi || true' EXIT
errore_backup() {
    riaccendi || true
    errore "$1: non aggiorno (il sito è com'era prima)"
}

(umask 077 && mysqldump --defaults-extra-file="$FILE_DB" --single-transaction --no-tablespaces "$DB_NOME" | gzip >"$COPIA/database.sql.gz") \
    || errore_backup "backup del database non riuscito"
# grep -q legge da un file a parte: in una pipe chiuderebbe gzip a metà, e con pipefail sembrerebbe un errore.
{ gzip -t "$COPIA/database.sql.gz" && grep -q 'CREATE TABLE' < <(gzip -dc "$COPIA/database.sql.gz"); } \
    || errore_backup "il backup del database è vuoto o rovinato"
info "database $DB_NOME: $COPIA/database.sql.gz"

# Quello che git non contiene e l'aggiornamento cambia; i dati caricati (storage, foto) restano dove sono.
DA_SALVARE=()
for percorso in .env vendor public/build bootstrap/cache; do
    [[ ! -e "$percorso" ]] || DA_SALVARE+=("$percorso")
done
(umask 077 && tar -czf "$COPIA/file.tar.gz" --exclude=.git "${DA_SALVARE[@]}") \
    || errore_backup "backup delle librerie e dei file compilati non riuscito"
printf '%s\n' "$PRIMA" >"$COPIA/commit"
info "librerie, CSS/JS e .env: $COPIA/file.tar.gz"
trap - EXIT

# Si tengono solo le ultime copie fatte da questo script, compresa questa.
copie=()
for vecchia in "$CARTELLA_COPIE"/[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]-[0-9][0-9][0-9][0-9][0-9][0-9]; do
    [[ -d "$vecchia" ]] && copie+=("$vecchia")
done
# Il glob le dà in ordine di data: si cancellano le più vecchie.
for ((i = 0; i < ${#copie[@]} - COPIE_DA_TENERE; i++)); do
    rm -rf "${copie[i]:?}"
done

# --- Aggiornamento ----------------------------------------------------------------------------

passo "Aggiornamento"

ripristina() {
    local motivo=$1 riuscito=si
    set +e
    trap - ERR
    printf '\n%sAggiornamento non riuscito: %s%s\n' "$ROSSO" "$motivo" "$NORMALE"
    passo "Ripristino della versione precedente"
    [[ $GIA_CHIUSO == si ]] || artisan down >/dev/null 2>&1
    if git reset --quiet --hard "$PRIMA"; then
        info "codice rimesso com'era"
    else
        riuscito=no; avviso "codice non ripristinato (git reset)"
    fi
    rm -rf vendor public/build bootstrap/cache/*.php "$SITO"/public/.build-nuova.*
    if tar -xzf "$COPIA/file.tar.gz"; then
        info "librerie e CSS/JS rimessi com'erano"
    else
        riuscito=no; avviso "non riesco a leggere $COPIA/file.tar.gz"
    fi
    # Si tolgono tutte le tabelle (anche quelle create dalla versione nuova) e si ricarica il backup.
    local tabelle
    tabelle=$(db -N -e "SELECT CONCAT('\`', table_name, '\`') FROM information_schema.tables WHERE table_schema = DATABASE()" "$DB_NOME" | paste -sd, -)
    if { [[ -z "$tabelle" ]] || db -e "SET FOREIGN_KEY_CHECKS=0; DROP TABLE IF EXISTS $tabelle;" "$DB_NOME"; } \
        && gzip -dc "$COPIA/database.sql.gz" | db "$DB_NOME"; then
        info "database rimesso com'era prima dell'aggiornamento"
    else
        riuscito=no; avviso "database non ripristinato: il backup è in $COPIA/database.sql.gz"
    fi
    artisan view:clear >/dev/null 2>&1
    artisan config:cache >/dev/null 2>&1
    artisan route:cache >/dev/null 2>&1
    artisan view:cache >/dev/null 2>&1
    if [[ $GIA_CHIUSO == si ]]; then
        info "il sito resta chiuso per manutenzione, come prima"
    else
        artisan up >/dev/null 2>&1 && info "sito riacceso"
    fi
    local codice
    codice=$(prova_sito)
    if [[ $riuscito == si && ( "$codice" == 200 || "$codice" == 000 || "$codice" == "non provato" ) ]]; then
        printf '\n%sIl sito è tornato alla versione precedente (prova della pagina /up: %s).%s\n' "$GIALLO" "$codice" "$NORMALE"
    else
        printf '\n%sRipristino incompleto (pagina /up: codice %s): backup in %s%s\n' "$ROSSO" "$codice" "$COPIA" "$NORMALE"
    fi
    printf 'Dettagli: %s\n' "$LOG"
    exit 1
}
trap 'ripristina "errore imprevisto alla riga $LINENO"' ERR

if [[ "$PRIMA" != "$NUOVA" ]]; then
    git merge --ff-only --quiet "$NUOVA" || ripristina "git non riesce a portare il codice alla versione nuova"
    info "codice aggiornato"
fi

# File in cache della versione di prima (pacchetti, servizi, configurazione, rotte): si rifanno.
rm -f bootstrap/cache/*.php
composer_lancia "$PHP" install --no-dev --optimize-autoloader --no-interaction --no-progress \
    || ripristina "composer install non riuscito"
info "librerie PHP installate"

nuova_build=$(mktemp -d "$SITO/public/.build-nuova.XXXXXX")
git archive "$COMPILATO" | tar -xf - -C "$nuova_build" || ripristina "non riesco a estrarre CSS e JavaScript dal ramo $RAMO_COMPILATO"
rm -f "$nuova_build/COMMIT"
[[ -f "$nuova_build/manifest.json" ]] || ripristina "nel ramo $RAMO_COMPILATO manca manifest.json"
chmod -R u+rwX,go+rX "$nuova_build"
chmod 755 "$nuova_build"
rm -rf public/build
mv "$nuova_build" public/build
info "CSS e JavaScript aggiornati"

artisan migrate --force || ripristina "l'aggiornamento del database non è riuscito"
artisan view:clear >/dev/null
artisan config:cache >/dev/null
artisan route:cache >/dev/null
artisan view:cache >/dev/null
riaccendi
trap - ERR

codice=$(prova_sito)
case "$codice" in
    200) info "il sito risponde (pagina /up)" ;;
    000) avviso "non riesco a raggiungere $(env_leggi APP_URL) da qui: prova il sito dal browser" ;;
    "non provato") avviso "manca curl o APP_URL: prova il sito dal browser" ;;
    *) ripristina "dopo l'aggiornamento la pagina /up risponde con il codice $codice" ;;
esac

# Lanciato da pubblica.sh il controllo lo fa lui, dopo i suoi.
if [[ -z "${UC_DA_PUBBLICA:-}" ]]; then
    passo "Controllo della configurazione (php artisan uc:controlla)"
    artisan uc:controlla || avviso "ci sono voci DA CORREGGERE: leggile qui sopra"
fi

printf '\n%sAggiornamento completato:%s %s\n' "$VERDE" "$NORMALE" "$(git log -1 --format='%h %s' HEAD)"
printf '  Backup di prima:  %s (si tengono le ultime %s)\n' "$COPIA" "$COPIE_DA_TENERE"
printf '  Registro:         %s\n' "$LOG"
if [[ $GIA_CHIUSO == si ]]; then
    printf '\n%sIl sito resta chiuso per manutenzione.%s Per riaprirlo:  %s/scripts/hosting/pubblica.sh --apri\n' "$GIALLO" "$NORMALE" "$SITO"
fi
