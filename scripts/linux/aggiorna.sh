#!/usr/bin/env bash
# Aggiorna il sito installato con scripts/linux/installa.sh all'ultima versione del repository:
# scarica le novità (git), fa un backup del database e del codice installato, mette il sito in
# manutenzione, rilancia l'installazione con le stesse opzioni e prova il sito. Se qualcosa va storto
# rimette la versione di prima (codice e database) e riaccende il sito.
#
#   sudo scripts/linux/aggiorna.sh               aggiorna, se c'è una versione nuova
#   sudo scripts/linux/aggiorna.sh --controlla   dice solo se c'è una versione nuova
#   sudo scripts/linux/aggiorna.sh --forza       rifà l'aggiornamento anche senza novità
#   sudo scripts/linux/aggiorna.sh --senza-scaricare
#                                                usa il codice già presente nella cartella
#                                                (dopo un git pull fatto a mano)
#   sudo scripts/linux/aggiorna.sh --token       chiede un token GitHub (PAT) per il repository
#                                                privato e lo ricorda per le volte dopo
#   sudo scripts/linux/aggiorna.sh --token-file FILE   come --token, leggendolo da un file
#   sudo scripts/linux/aggiorna.sh --dimentica-token   cancella il token salvato
#   sudo scripts/linux/aggiorna.sh --opzioni-predefinite
#                                                per le installazioni fatte prima di questo script
#                                                senza opzioni (porte 80 e 443)
#
# Le altre opzioni (per esempio --porta-http 8080) passano a installa.sh e si aggiungono a quelle
# dell'ultima installazione, salvate in /etc/universe-calisthenics.conf. Guida: docs/installazione-automatica.md

set -Eeuo pipefail
umask 022

# git pull cambia anche questo file mentre gira, e bash lo legge a pezzi: si lavora su una copia.
if [[ -z "${UC_AGGIORNA_COPIA:-}" ]]; then
    copia=$(mktemp)
    cp "${BASH_SOURCE[0]}" "$copia"
    UC_AGGIORNA_COPIA=$copia UC_SORGENTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)" exec bash "$copia" "$@"
fi
SORGENTE=$UC_SORGENTE
rm -f "$UC_AGGIORNA_COPIA"

LOG=/var/log/universe-calisthenics-aggiornamento.log
CONFIGURAZIONE=/etc/universe-calisthenics.conf
CARTELLA_COPIE=/var/backups/universe-calisthenics-aggiornamenti
COPIE_DA_TENERE=3
# Token GitHub per il repository privato: leggibile solo da root, mai nel repository né nei registri.
FILE_TOKEN=/root/.config/universe-calisthenics/github-token

if [[ -t 1 ]]; then
    VERDE=$'\e[32m'; GIALLO=$'\e[33m'; ROSSO=$'\e[31m'; GRASSETTO=$'\e[1m'; NORMALE=$'\e[0m'
else
    VERDE=""; GIALLO=""; ROSSO=""; GRASSETTO=""; NORMALE=""
fi
passo() { printf '\n%s==> %s%s\n' "$GRASSETTO" "$*" "$NORMALE"; }
info() { printf '    %s\n' "$*"; }
avviso() { printf '%s    ATTENZIONE: %s%s\n' "$GIALLO" "$*" "$NORMALE"; }
errore() { printf '%sERRORE: %s%s\n' "$ROSSO" "$*" "$NORMALE" >&2; exit 1; }

aiuto() { sed -n '2,24p' "$SORGENTE/scripts/linux/aggiorna.sh" | sed 's/^# \{0,1\}//'; }

CONTROLLA=no
FORZA=no
SCARICA=si
OPZIONI_EXTRA=()
CHIEDI_TOKEN=no
FILE_TOKEN_NUOVO=""
DIMENTICA_TOKEN=no
OPZIONI_PREDEFINITE=no
while [[ $# -gt 0 ]]; do
    case "$1" in
        --token) CHIEDI_TOKEN=si ;;
        --token-file)
            [[ $# -ge 2 && -n "$2" ]] || errore "manca il file di --token-file"
            FILE_TOKEN_NUOVO=$2; shift ;;
        --dimentica-token) DIMENTICA_TOKEN=si ;;
        --opzioni-predefinite) OPZIONI_PREDEFINITE=si ;;
        --controlla) CONTROLLA=si ;;
        --forza) FORZA=si ;;
        --senza-scaricare) SCARICA=no ;;
        --help|-h|--aiuto) aiuto; exit 0 ;;
        --si|-y) ;;
        *) OPZIONI_EXTRA+=("$1") ;;
    esac
    shift
done

[[ $EUID -eq 0 ]] || errore "lancia lo script come root: sudo $SORGENTE/scripts/linux/aggiorna.sh"
if [[ $DIMENTICA_TOKEN == si ]]; then
    rm -f "$FILE_TOKEN"
    info "token GitHub cancellato"
    exit 0
fi
[[ -r $CONFIGURAZIONE ]] || errore "il sito non è installato: prima sudo scripts/linux/installa.sh"
# shellcheck disable=SC1090
. "$CONFIGURAZIONE"
[[ -d "${CARTELLA:-}" ]] || errore "non trovo la cartella del sito indicata in $CONFIGURAZIONE"
[[ -d "$SORGENTE/.git" ]] || errore "$SORGENTE non è una copia git del progetto: aggiorna i file e rilancia installa.sh"
command -v git >/dev/null || errore "manca git"
command -v universe-artisan >/dev/null || errore "manca universe-artisan: rilancia prima sudo scripts/linux/installa.sh una volta"

touch "$LOG"
chmod 600 "$LOG"
exec > >(tee -a "$LOG") 2>&1
printf '\n%sUniverse Calisthenics: aggiornamento del %s%s\n' "$GRASSETTO" "$(date '+%d.%m.%Y %H:%M')" "$NORMALE"

# --- Utilità ----------------------------------------------------------------------------------

# git gira con l'utente a cui appartiene la cartella clonata: così usa le sue credenziali e non
# lascia file di root nel repository.
PROPRIETARIO=$(stat -c %U "$SORGENTE")
CASA=$(getent passwd "$PROPRIETARIO" | cut -d: -f6)
git_repo() {
    if [[ $PROPRIETARIO == root ]]; then
        GIT_TERMINAL_PROMPT=0 GIT_SSH_COMMAND="${GIT_SSH_COMMAND:-ssh -o BatchMode=yes}" git -C "$SORGENTE" "$@"
    else
        (cd / && runuser -u "$PROPRIETARIO" -- env HOME="$CASA" GIT_TERMINAL_PROMPT=0 GIT_SSH_COMMAND="${GIT_SSH_COMMAND:-ssh -o BatchMode=yes}" git -C "$SORGENTE" "$@")
    fi
}

# Con un token, i comandi che parlano con GitHub lo passano in un'intestazione HTTP data per
# variabili d'ambiente: non finisce nella configurazione del repository, nella riga di comando o nei
# registri. Un remoto SSH (git@github.com:...) si raggiunge in HTTPS, dove il token vale.
TOKEN=""
git_remoto() {
    if [[ -z "$TOKEN" ]]; then git_repo "$@"; return; fi
    (
        GIT_CONFIG_COUNT=3
        GIT_CONFIG_KEY_0=http.https://github.com/.extraHeader
        GIT_CONFIG_VALUE_0="Authorization: Basic $(printf 'x-access-token:%s' "$TOKEN" | base64 -w0)"
        GIT_CONFIG_KEY_1=url.https://github.com/.insteadOf
        GIT_CONFIG_VALUE_1=git@github.com:
        GIT_CONFIG_KEY_2=url.https://github.com/.insteadOf
        GIT_CONFIG_VALUE_2=ssh://git@github.com/
        export GIT_CONFIG_COUNT GIT_CONFIG_KEY_0 GIT_CONFIG_VALUE_0 GIT_CONFIG_KEY_1 GIT_CONFIG_VALUE_1 GIT_CONFIG_KEY_2 GIT_CONFIG_VALUE_2
        git_repo "$@"
    )
}

salva_token() {
    install -d -m 700 "$(dirname "$FILE_TOKEN")"
    (umask 077 && printf '%s\n' "$TOKEN" >"$FILE_TOKEN")
    info "token salvato in $FILE_TOKEN (lo legge solo root; si toglie con --dimentica-token)"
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

servizio() {
    if [[ -d /run/systemd/system ]]; then systemctl "$1" "$2"; else service "$2" "$1"; fi
}

env_leggi() {
    local valore
    valore=$(sed -n "s/^$1=//p" "$CARTELLA/.env" | tail -n 1)
    valore=${valore%\"}; valore=${valore#\"}; valore=${valore%\'}; valore=${valore#\'}
    printf '%s' "$valore"
}

prova_sito() {
    # Stampa il codice HTTP della pagina iniziale, provata come nell'installazione.
    local codice=000
    if [[ -z "${DOMINIO:-}" ]]; then printf 'non provato'; return; fi
    for _ in $(seq 1 15); do
        if [[ ${HTTP_LAN:-no} == si ]]; then
            codice=$(curl --noproxy '*' -s -o /dev/null -w '%{http_code}' -H "Host: $DOMINIO" "http://127.0.0.1:$PORTA_HTTP/" || true)
        else
            codice=$(curl --noproxy '*' -sk -o /dev/null -w '%{http_code}' --resolve "$DOMINIO:$PORTA_HTTPS:127.0.0.1" "https://$DOMINIO:$PORTA_HTTPS/" || true)
        fi
        [[ "$codice" == 200 ]] && break
        sleep 2
    done
    printf '%s' "$codice"
}

# --- Versione nuova ---------------------------------------------------------------------------

passo "Versione nuova"

if [[ -n "$(git_repo status --porcelain --untracked-files=no)" ]]; then
    git_repo status --short --untracked-files=no
    errore "in $SORGENTE ci sono file modificati a mano (elencati qui sopra): salvali o annullali e rilancia"
fi
RAMO=$(git_repo symbolic-ref --quiet --short HEAD) || errore "in $SORGENTE non c'è un ramo attivo (git checkout del ramo e rilancia)"
PRIMA=$(git_repo rev-parse HEAD)

if [[ $SCARICA == si ]]; then
    git_repo rev-parse --abbrev-ref '@{u}' >/dev/null 2>&1 \
        || errore "il ramo $RAMO non segue un ramo remoto: imposta git branch --set-upstream-to, oppure usa --senza-scaricare"
    if [[ -n "$FILE_TOKEN_NUOVO" ]]; then
        [[ -r "$FILE_TOKEN_NUOVO" ]] || errore "non riesco a leggere $FILE_TOKEN_NUOVO"
        TOKEN=$(tr -d '[:space:]' <"$FILE_TOKEN_NUOVO")
        [[ -n "$TOKEN" ]] || errore "$FILE_TOKEN_NUOVO è vuoto"
    elif [[ $CHIEDI_TOKEN == si ]]; then
        chiedi_token || errore "nessun token inserito"
    elif [[ -r "$FILE_TOKEN" ]]; then
        TOKEN=$(tr -d '[:space:]' <"$FILE_TOKEN")
    fi
    if git_remoto fetch --quiet; then
        [[ -z "$FILE_TOKEN_NUOVO" && $CHIEDI_TOKEN == no ]] || salva_token
    elif [[ -n "$TOKEN" ]]; then
        errore "git fetch non riuscito con il token GitHub: controlla che non sia scaduto e che dia accesso in lettura (Contents) al repository, poi rilancia con --token"
    elif chiedi_token && git_remoto fetch --quiet; then
        salva_token
    else
        errore "non riesco a scaricare le novità (git fetch come $PROPRIETARIO): se il repository è privato rilancia con --token, altrimenti controlla la rete, oppure fai git pull a mano e usa --senza-scaricare"
    fi
    NUOVA=$(git_repo rev-parse '@{u}')
    git_repo merge-base --is-ancestor "$PRIMA" "$NUOVA" \
        || errore "il ramo $RAMO ha commit che il remoto non ha: sistemalo a mano (git status) e rilancia"
else
    NUOVA=$PRIMA
fi

INSTALLATA=$(sed -n 's/^commit=//p' "$CARTELLA/.universe-calisthenics" 2>/dev/null || true)
if [[ -n "$INSTALLATA" ]]; then
    info "installata: $(git_repo log -1 --format='%h %cd %s' --date=format:'%d.%m.%Y' "$INSTALLATA" 2>/dev/null || echo "${INSTALLATA:0:7}")"
else
    info "installata: versione non registrata (installazione precedente a questo script)"
fi
info "disponibile: $(git_repo log -1 --format='%h %cd %s' --date=format:'%d.%m.%Y' "$NUOVA")"

if [[ "$INSTALLATA" == "$NUOVA" && $FORZA == no ]]; then
    printf '\n%sIl sito è già all'"'"'ultima versione.%s\n' "$VERDE" "$NORMALE"
    exit 0
fi
if [[ -n "$INSTALLATA" && "$INSTALLATA" != "$NUOVA" ]] && git_repo cat-file -e "$INSTALLATA^{commit}" 2>/dev/null \
    && git_repo merge-base --is-ancestor "$INSTALLATA" "$NUOVA"; then
    info "novità:"
    git_repo log -n 30 --format='      %h %s' "$INSTALLATA..$NUOVA"
fi
if [[ $CONTROLLA == si ]]; then
    printf '\n%sC'"'"'è una versione nuova: per installarla  sudo %s/scripts/linux/aggiorna.sh%s\n' "$VERDE" "$SORGENTE" "$NORMALE"
    exit 0
fi

# Opzioni dell'installazione: quelle salvate dall'ultima installazione, più quelle date ora (che per
# le opzioni con un valore vincono, perché installa.sh tiene l'ultima).
OPZIONI=()
if [[ -n "${OPZIONI_INSTALLAZIONE:-}" ]]; then
    eval "OPZIONI=($OPZIONI_INSTALLAZIONE)"
elif [[ -z "${OPZIONI_INSTALLAZIONE+x}" && ${#OPZIONI_EXTRA[@]} -eq 0 && $OPZIONI_PREDEFINITE == no ]]; then
    # Senza le opzioni di prima (porte, dominio) l'installazione cambierebbe il sito: meglio fermarsi
    # prima di toccare qualcosa.
    errore "le opzioni della prima installazione non sono registrate (installazione precedente a questo script). Ripassale, per esempio: sudo $SORGENTE/scripts/linux/aggiorna.sh --porta-http 8080 --porta-https 8443. Se non ne avevi usate: --opzioni-predefinite"
fi
OPZIONI+=("${OPZIONI_EXTRA[@]}")
info "opzioni dell'installazione: ${OPZIONI[*]:-(nessuna)}"

# --- Backup -----------------------------------------------------------------------------------

passo "Backup prima dell'aggiornamento"

COPIA="$CARTELLA_COPIE/$(date +%Y%m%d-%H%M%S)"
install -d -m 700 "$CARTELLA_COPIE"
install -d -m 700 "$COPIA"

DB_NOME=$(env_leggi DB_DATABASE)
[[ -n "$DB_NOME" ]] || errore "nel .env manca DB_DATABASE"
if command -v mariadb-dump >/dev/null; then DUMP=mariadb-dump; else DUMP=mysqldump; fi
if command -v mariadb >/dev/null; then DB_CLI=mariadb; else DB_CLI=mysql; fi

# In manutenzione prima del backup: così niente cambia nel database tra il backup e l'aggiornamento.
universe-artisan down --retry=60 >/dev/null 2>&1 && info "sito in manutenzione" \
    || avviso "non riesco a mettere il sito in manutenzione: aggiorno lo stesso"
# Qualunque uscita durante il backup riaccende il sito (tolto a backup finito).
trap 'universe-artisan up >/dev/null 2>&1 || true' EXIT
# Se il backup non riesce si riaccende il sito senza aver cambiato niente.
errore_backup() {
    universe-artisan up >/dev/null 2>&1 || true
    errore "$1: non aggiorno (il sito è di nuovo acceso)"
}

"$DUMP" --single-transaction --routines --triggers --events --databases "$DB_NOME" | gzip >"$COPIA/database.sql.gz" \
    || errore_backup "backup del database non riuscito"
gzip -t "$COPIA/database.sql.gz" && zgrep -q 'CREATE TABLE' "$COPIA/database.sql.gz" \
    || errore_backup "il backup del database è vuoto o rovinato"
info "database $DB_NOME: $COPIA/database.sql.gz"

# Il codice installato così com'è (con vendor, build e .env); i dati caricati (storage, foto) non
# cambiano con l'aggiornamento e restano dove sono.
tar -C "$CARTELLA" -czf "$COPIA/codice.tar.gz" \
    --exclude='./storage' --exclude='./public/media' --exclude='./node_modules' . \
    || errore_backup "backup del codice non riuscito"
info "codice: $COPIA/codice.tar.gz"
# La configurazione di sistema scritta da installa.sh (server web, PHP, cron, certificato, comandi).
FILE_SISTEMA() {
    find /etc -name '*universe-calisthenics*' -print 2>/dev/null || true
    if [[ -e /usr/local/bin/universe-artisan ]]; then echo /usr/local/bin/universe-artisan; fi
}
FILE_SISTEMA | sort >"$COPIA/sistema.elenco"
tar -czPf "$COPIA/sistema.tar.gz" -T "$COPIA/sistema.elenco" \
    || errore_backup "backup della configurazione di sistema non riuscito"
info "configurazione di sistema: $COPIA/sistema.tar.gz"
trap - EXIT

# Si tengono solo le ultime copie fatte da questo script, compresa questa (le altre cartelle non si toccano).
find "$CARTELLA_COPIE" -mindepth 1 -maxdepth 1 -type d -regextype posix-extended -regex '.*/[0-9]{8}-[0-9]{6}' -printf '%f\n' \
    | sort -r | tail -n +$((COPIE_DA_TENERE + 1)) | while read -r vecchia; do
        rm -rf "${CARTELLA_COPIE:?}/$vecchia"
    done
printf '%s\n' "$PRIMA" >"$COPIA/commit-repository"

# --- Aggiornamento ----------------------------------------------------------------------------

passo "Aggiornamento"

ripristina() {
    local motivo=$1
    set +e
    trap - ERR
    printf '\n%sAggiornamento non riuscito: %s%s\n' "$ROSSO" "$motivo" "$NORMALE"
    passo "Ripristino della versione precedente"
    local estratta riuscito=si
    estratta=$(mktemp -d)
    if tar -C "$estratta" -xzpf "$COPIA/codice.tar.gz"; then
        rsync -a --delete --exclude='/storage/' --exclude='/public/media/' --exclude='/node_modules/' \
            "$estratta/" "$CARTELLA/" && info "codice rimesso com'era" || { riuscito=no; avviso "codice non ripristinato"; }
    else
        riuscito=no; avviso "non riesco a leggere $COPIA/codice.tar.gz"
    fi
    rm -rf "$estratta"
    # Configurazione di sistema: si tolgono i file che l'aggiornamento ha aggiunto e si rimettono gli altri.
    local file
    while read -r file; do
        grep -qxF -- "$file" "$COPIA/sistema.elenco" || rm -rf -- "$file"
    done < <(FILE_SISTEMA)
    if tar -xzPpf "$COPIA/sistema.tar.gz"; then
        info "configurazione di sistema rimessa com'era"
    else
        riuscito=no; avviso "configurazione di sistema non ripristinata: è in $COPIA/sistema.tar.gz"
    fi
    # shellcheck disable=SC1090
    . "$CONFIGURAZIONE"
    if [[ -n "${SERVIZIO_WEB:-}" ]]; then
        servizio reload "$SERVIZIO_WEB" >/dev/null 2>&1 || { riuscito=no; avviso "il server web ($SERVIZIO_WEB) non accetta la configurazione di prima"; }
    fi
    if "$DB_CLI" -e "DROP DATABASE IF EXISTS \`$DB_NOME\`" && zcat "$COPIA/database.sql.gz" | "$DB_CLI"; then
        info "database rimesso com'era prima dell'aggiornamento"
    else
        riuscito=no; avviso "database non ripristinato: il backup è in $COPIA/database.sql.gz"
    fi
    # PHP tiene in memoria il codice compilato: si ricarica.
    [[ -n "${SERVIZIO_PHP:-}" ]] && servizio reload "$SERVIZIO_PHP" >/dev/null 2>&1
    # Le viste compilate stanno in storage (fuori dal backup) e i file rimessi hanno la data di prima:
    # senza pulirle resterebbero quelle della versione nuova.
    universe-artisan view:clear >/dev/null 2>&1
    universe-artisan view:cache >/dev/null 2>&1
    universe-artisan queue:restart >/dev/null 2>&1
    universe-artisan up >/dev/null 2>&1 && info "sito riacceso"
    local codice
    codice=$(prova_sito)
    if [[ $riuscito == si && "$codice" == 200 ]]; then
        printf '\n%sIl sito è tornato alla versione precedente e risponde.%s\n' "$GIALLO" "$NORMALE"
    else
        printf '\n%sRipristino incompleto (pagina iniziale: codice %s): backup in %s%s\n' "$ROSSO" "$codice" "$COPIA" "$NORMALE"
    fi
    printf 'Dettagli: %s e /var/log/universe-calisthenics-installazione.log\n' "$LOG"
    printf 'La cartella %s resta aggiornata: rilancia aggiorna.sh quando il problema è risolto.\n' "$SORGENTE"
    exit 1
}
trap 'ripristina "errore imprevisto alla riga $LINENO"' ERR

if [[ "$PRIMA" != "$NUOVA" ]]; then
    git_repo merge --ff-only --quiet "$NUOVA" || ripristina "git non riesce a portare $SORGENTE alla versione nuova"
    info "codice scaricato in $SORGENTE"
fi

# Lo script di installazione è quello della versione nuova: legge di nuovo questo file da zero.
bash "$SORGENTE/scripts/linux/installa.sh" --si "${OPZIONI[@]}" || ripristina "l'installazione della versione nuova si è fermata"

# La configurazione può essere cambiata: si rilegge per provare il sito all'indirizzo giusto.
# shellcheck disable=SC1090
. "$CONFIGURAZIONE"
universe-artisan up >/dev/null 2>&1 || true
codice=$(prova_sito)
[[ "$codice" == 200 ]] || ripristina "dopo l'aggiornamento la pagina iniziale risponde con il codice $codice"

printf '\n%sAggiornamento completato:%s %s\n' "$VERDE" "$NORMALE" "$(git_repo log -1 --format='%h %s' "$NUOVA")"
printf '  Backup di prima:  %s (si tengono le ultime %s)\n' "$COPIA" "$COPIE_DA_TENERE"
printf '  Registro:         %s\n' "$LOG"
