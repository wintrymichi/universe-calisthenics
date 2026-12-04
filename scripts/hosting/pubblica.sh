#!/usr/bin/env bash
# Pubblica il sito su un hosting condiviso (per esempio Hostpoint) con un solo comando, in SSH e senza
# sudo. Si lancia dalla cartella del sito scaricata con git (fuori da ~/www):
#
#   scripts/hosting/pubblica.sh            la prima volta installa, le volte dopo aggiorna; poi
#                                          sistema le impostazioni di PHP e controlla tutto
#   scripts/hosting/pubblica.sh --apri     apre il sito a tutti (fine della manutenzione)
#   scripts/hosting/pubblica.sh --chiudi   chiude il sito per manutenzione e dà il link per entrare tu
#   scripts/hosting/pubblica.sh --stato    dice se il sito è aperto o chiuso e rifà tutti i controlli
#
# Dopo la prima installazione il sito resta chiuso per manutenzione: i visitatori vedono «Il nuovo sito
# arriva a breve», tu entri da un link segreto per caricare foto e testi, e quando è pronto lo apri con
# --apri. Gli aggiornamenti non lo riaprono da soli.
#
# Le altre opzioni passano a installa.sh (la prima volta) o ad aggiorna.sh (dopo), per esempio
# --token, --forza, --aperto, --url ... (vedi i due script con --aiuto). Guida: docs/hosting.md
#
# Controlli fatti da qui: versione e estensioni di PHP, database, .env (debug spento, HTTPS),
# uc:controlla, cron attivo, che /.env, /composer.json, /.git e i log non si possano scaricare, che
# http:// porti a https://, che CSS e cartella delle foto rispondano bene e che il sito sia
# aperto o chiuso come deve. Quello che si fa solo dal pannello di Hostpoint lo dice alla fine.

# shellcheck disable=SC2016 # codice PHP tra apici singoli, apposta
set -Eeuo pipefail
umask 022

# git cambia anche questo file durante l'aggiornamento, e bash lo legge a pezzi: si lavora su una copia.
if [[ -z "${UC_PUBBLICA_COPIA:-}" ]]; then
    copia=$(mktemp "${TMPDIR:-/tmp}/uc-pubblica.XXXXXX")
    cp "${BASH_SOURCE[0]}" "$copia"
    UC_PUBBLICA_COPIA=$copia UC_SORGENTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd -P)" exec bash "$copia" "$@"
fi
SITO=$UC_SORGENTE
rm -f "$UC_PUBBLICA_COPIA"

PHP=${UC_PHP:-php}

if [[ -t 1 ]]; then
    VERDE=$'\e[32m'; GIALLO=$'\e[33m'; ROSSO=$'\e[31m'; GRASSETTO=$'\e[1m'; NORMALE=$'\e[0m'
else
    VERDE=""; GIALLO=""; ROSSO=""; GRASSETTO=""; NORMALE=""
fi
passo() { printf '\n%s==> %s%s\n' "$GRASSETTO" "$*" "$NORMALE"; }
info() { printf '    %s\n' "$*"; }
errore() { printf '%sERRORE: %s%s\n' "$ROSSO" "$*" "$NORMALE" >&2; exit 1; }

PROBLEMI=0
ok() { printf '    %sOK%s          %s\n' "$VERDE" "$NORMALE" "$*"; }
attenzione() { printf '    %sATTENZIONE%s  %s\n' "$GIALLO" "$NORMALE" "$*"; }
grave() { printf '    %sDA CORREGGERE%s %s\n' "$ROSSO" "$NORMALE" "$*"; PROBLEMI=$((PROBLEMI + 1)); }

aiuto() { sed -n '2,21p' "$SITO/scripts/hosting/pubblica.sh" | sed 's/^# \{0,1\}//'; }

AZIONE=pubblica
ALTRE=()
for opzione in "$@"; do
    case "$opzione" in
        --apri) AZIONE=apri ;;
        --chiudi) AZIONE=chiudi ;;
        --stato) AZIONE=stato ;;
        --help|-h|--aiuto) aiuto; exit 0 ;;
        *) ALTRE+=("$opzione") ;;
    esac
done
if [[ $AZIONE != pubblica && ${#ALTRE[@]} -gt 0 ]]; then
    errore "--$AZIONE non va insieme ad altre opzioni (${ALTRE[*]})"
fi

[[ $(id -u) -ne 0 ]] || errore "su un hosting condiviso lo script si lancia senza sudo; su un server tuo usa scripts/linux/"
cd "$SITO"
[[ -f artisan && -d .git ]] || errore "$SITO non è una copia git del sito"
command -v "$PHP" >/dev/null || errore "manca php ($PHP)"

artisan() { "$PHP" artisan "$@"; }

env_leggi() {
    local valore
    valore=$(sed -n "s/^$1=//p" .env | tail -n 1)
    valore=${valore%$'\r'}
    if [[ ${#valore} -ge 2 && $valore == \"*\" ]]; then
        valore=${valore:1:${#valore}-2}
        valore=${valore//\\\\/$'\x01'}; valore=${valore//\\\"/\"}; valore=${valore//\\\$/\$}
        valore=${valore//$'\x01'/\\}
    elif [[ ${#valore} -ge 2 && $valore == \'*\' ]]; then
        valore=${valore:1:${#valore}-2}
    fi
    printf '%s' "$valore"
}

installato() { [[ -f .env && -n "$(env_leggi APP_KEY)" && -d vendor ]]; }
chiuso() { [[ -f storage/framework/down ]]; }
segreto() {
    "$PHP" -r '$d = json_decode((string) @file_get_contents("storage/framework/down"), true); echo is_array($d) ? ($d["secret"] ?? "") : "";'
}
indirizzo() { local u; u=$(env_leggi APP_URL); printf '%s' "${u%/}"; }

link_per_entrare() {
    local s
    s=$(segreto)
    if [[ -z "$s" ]]; then
        attenzione "il sito è chiuso senza link per entrare: rilancia con --chiudi per averne uno"
        return
    fi
    printf '\n    Link per entrare tu mentre il sito è chiuso (vale 12 ore su quel browser, poi riaprilo):\n'
    printf '       %s%s/%s%s\n' "$GRASSETTO" "$(indirizzo)" "$s" "$NORMALE"
    printf '    Non darlo a nessuno: chi ce l'"'"'ha vede il sito prima dell'"'"'apertura.\n'
}

# --- Apri e chiudi ----------------------------------------------------------------------------

chiudi_sito() {
    if chiuso && [[ -n "$(segreto)" ]]; then
        info "il sito è già chiuso per manutenzione"
    else
        rm -f storage/framework/apertura
        artisan down --secret="$("$PHP" -r 'echo bin2hex(random_bytes(16));')" --retry=60 >/dev/null
        info "sito chiuso: i visitatori vedono «Sito in manutenzione»"
    fi
    link_per_entrare
}

apri_sito() {
    if chiuso; then
        artisan up >/dev/null
        rm -f storage/framework/apertura
        printf '\n%sIl sito è aperto a tutti.%s\n' "$VERDE" "$NORMALE"
    else
        info "il sito era già aperto"
    fi
}

# --- Impostazioni di PHP (.user.ini) ----------------------------------------------------------

# Su Hostpoint (PHP-FPM) le impostazioni di PHP del sito stanno nel file .user.ini della cartella del
# sito, che qui è public/: è lo stesso file che scrive il pannello in «PHP Settings». Si cambiano solo
# queste righe, il resto resta com'è. Dal web non si scarica: public/.htaccess rifiuta i file che
# iniziano con un punto (RewriteRule (^|/)\. → 403).
imposta_php() {
    local esito
    esito=$(UC_INI="public/.user.ini" "$PHP" -r '
        $file = getenv("UC_INI");
        $voluti = ["upload_max_filesize" => "16M", "post_max_size" => "64M", "memory_limit" => "256M", "max_file_uploads" => "20"];
        $righe = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES) : [];
        $prima = $righe;
        foreach ($righe as $i => $riga) {
            foreach ($voluti as $chiave => $valore) {
                if (preg_match("/^\s*".preg_quote($chiave, "/")."\s*=/", $riga)) {
                    $righe[$i] = "$chiave = $valore";
                    unset($voluti[$chiave]);
                }
            }
        }
        foreach ($voluti as $chiave => $valore) {
            $righe[] = "$chiave = $valore";
        }
        if ($righe === $prima) {
            echo "uguale";
        } elseif (file_put_contents($file, implode("\n", $righe)."\n") !== false) {
            echo "cambiato";
        }
    ' || true)
    case "$esito" in
        cambiato) info "impostazioni di PHP scritte in public/.user.ini (il server le legge entro 5 minuti)" ;;
        uguale) ;;
        *) grave "non riesco a scrivere public/.user.ini: metti le impostazioni di PHP a mano nel pannello («PHP Settings»)"; return ;;
    esac
    ok "impostazioni di PHP per le foto (public/.user.ini: 16M per foto, 64M per invio, 20 file)"
}

# --- Controlli dal web ------------------------------------------------------------------------

# codice_e_corpo URL [curl...]: stampa il codice HTTP e salva la risposta in $CORPO.
CORPO=""
richiesta() {
    local url=$1
    shift
    curl -s -o "$CORPO" -w '%{http_code}' --max-time 20 "$@" "$url" 2>/dev/null || true
}

controlli_web() {
    local url
    url=$(indirizzo)
    if ! command -v curl >/dev/null; then attenzione "manca curl: prova il sito dal browser"; return; fi
    if [[ -z "$url" ]]; then grave "nel .env manca APP_URL"; return; fi
    CORPO=$(mktemp "${TMPDIR:-/tmp}/uc-corpo.XXXXXX")
    BISCOTTI=$(mktemp "${TMPDIR:-/tmp}/uc-biscotti.XXXXXX")
    controlli_web_con_file "$url" || true
    rm -f "$CORPO" "$BISCOTTI"
}

controlli_web_con_file() {
    local url=$1 codice s posizione css esposti=0

    codice=$(richiesta "$url/")
    if [[ $codice == 000 ]]; then
        attenzione "$url non si raggiunge da qui (il dominio punta già a Hostpoint? il certificato HTTPS è attivo?): prova dal browser"
        return
    fi

    # Aperto o chiuso, come deve essere.
    if chiuso; then
        if [[ $codice == 503 ]]; then ok "i visitatori vedono la pagina di attesa (codice 503)"
        else grave "il sito dovrebbe essere chiuso ma la home risponde $codice: il dominio apre davvero questa cartella?"; fi
        s=$(segreto)
        [[ -z "$s" ]] || curl -s -o /dev/null --max-time 20 -c "$BISCOTTI" "$url/$s" || true
    else
        if [[ $codice == 200 ]]; then ok "la home si apre (codice 200)"
        else grave "la home risponde con il codice $codice"; fi
    fi
    codice=$(richiesta "$url/up" -b "$BISCOTTI")
    if [[ $codice == 200 ]]; then ok "Laravel risponde (pagina /up)"
    else grave "la pagina /up risponde $codice: guarda storage/logs/laravel.log"; fi

    # http:// deve portare a https://.
    if [[ $url == https://* ]]; then
        posizione=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' --max-time 20 "http://${url#https://}/" 2>/dev/null || true)
        case "$posizione" in
            30[178]\ https://*) ok "http:// porta a https://" ;;
            000*) attenzione "http://${url#https://} non risponde: prova dal browser" ;;
            *) grave "http://${url#https://} non porta a https:// (risposta: $posizione). Nel pannello attiva il certificato SSL del sito" ;;
        esac
    fi

    # File che non devono mai uscire: una pagina di errore va bene, il file vero no.
    for percorso in .env composer.json composer.lock artisan .git/config storage/logs/laravel.log vendor/autoload.php; do
        codice=$(richiesta "$url/$percorso" -b "$BISCOTTI")
        if [[ $codice == 200 ]] && ! grep -qi '<html' "$CORPO"; then
            grave "https://…/$percorso si può scaricare: il dominio apre la cartella sbagliata (deve aprire solo public/)"
            esposti=$((esposti + 1))
        fi
    done
    [[ $esposti -gt 0 ]] || ok "/.env, /composer.json, /.git e i log non si possono scaricare"

    # CSS compilato servito come file.
    css=$("$PHP" -r '$m = json_decode((string) @file_get_contents("public/build/manifest.json"), true) ?: []; foreach ($m as $v) { if (str_ends_with($v["file"] ?? "", ".css")) { echo $v["file"]; break; } }')
    if [[ -n "$css" ]]; then
        codice=$(richiesta "$url/build/$css")
        if [[ $codice == 200 ]]; then ok "CSS e JavaScript si caricano"
        elif [[ $codice == 500 ]]; then grave "anche il CSS, che è un file e non passa da PHP, dà errore 500: il server non accetta una riga di public/.htaccess (di solito «Options»). Guarda il log degli errori nel pannello e fallo sistemare nel codice, non a mano"
        else grave "il CSS (/build/$css) risponde $codice: il sito si vedrebbe senza grafica"; fi
    fi

    # Cartella delle foto: con la sua .htaccess una foto che non c'è dà 404. Un 500 vuol dire che il
    # server non accetta qualcosa nella .htaccess (di solito la riga Options): le foto non si vedrebbero.
    codice=$(richiesta "$url/media/prova-inesistente.webp")
    case "$codice" in
        404|403) ok "cartella delle foto protetta e funzionante" ;;
        500) grave "la cartella delle foto dà errore 500: il server non accetta una riga di public/media/.htaccess (di solito «Options»). Non cambiarla a mano (l'aggiornamento si bloccherebbe): fallo sistemare nel codice" ;;
        *) attenzione "la cartella delle foto risponde $codice (atteso 404): dopo aver caricato una foto aprila dal browser" ;;
    esac
}

controllo_cron() {
    local file=storage/framework/schedule-ultimo-giro eta
    if [[ -f "$file" ]]; then
        eta=$(( $(date +%s) - $("$PHP" -r 'echo filemtime($argv[1]);' "$file") ))
        if [[ $eta -lt 900 ]]; then ok "il cron gira (ultimo giro $((eta / 60)) minuti fa)"; return; fi
        attenzione "il cron non gira da $((eta / 60)) minuti: controlla il cronjob nel pannello"
    else
        attenzione "il cron non è ancora attivo (o non ha ancora fatto il primo giro: ci vogliono 5 minuti)"
    fi
    CRON_MANCANTE=si
}

controlli() {
    passo "Controlli"
    PROBLEMI=0
    CRON_MANCANTE=no
    if "$PHP" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);'; then ok "PHP $("$PHP" -r 'echo PHP_VERSION;')"; else grave "serve PHP 8.3 o più recente"; fi
    if [[ "$(env_leggi APP_DEBUG)" == false ]]; then ok "debug spento (APP_DEBUG=false)"; else grave "nel .env APP_DEBUG deve essere false"; fi
    if [[ "$(env_leggi APP_ENV)" == production ]]; then ok "ambiente di produzione"; else grave "nel .env APP_ENV deve essere production"; fi
    if [[ "$(stat -c %a .env 2>/dev/null || stat -f %Lp .env)" == 600 ]]; then ok ".env leggibile solo da te"; else chmod 600 .env && ok ".env reso leggibile solo da te"; fi
    imposta_php
    controllo_cron
    controlli_web
    passo "Controllo della configurazione (php artisan uc:controlla)"
    artisan uc:controlla || PROBLEMI=$((PROBLEMI + 1))
}

da_fare_nel_pannello() {
    local numero=1
    printf '\n%sNel Control Panel di Hostpoint resta da fare:%s\n' "$GRASSETTO" "$NORMALE"
    if [[ ${CRON_MANCANTE:-no} == si ]]; then
        printf '  %s. «Advanced» → «Cronjob Manager» → nuovo cronjob ogni minuto (o ogni 5) con il comando\n' "$numero"
        printf '       cd %s && %s artisan schedule:run >/dev/null 2>&1\n' "$SITO" "$(command -v "$PHP")"
        printf '     (poi rilancia «scripts/hosting/pubblica.sh --stato» dopo 5 minuti: deve dire «il cron gira»)\n'
        numero=$((numero + 1))
    fi
    printf '  %s. «Websites» → il sito → «Web settings»: versione PHP «Default» (8.3 o più) e certificato\n' "$numero"
    printf '     SSL attivo. Le impostazioni di PHP per le foto le ha già scritte lo script.\n'
    numero=$((numero + 1))
    printf '  %s. Una volta sola: salva nel gestore di password APP_KEY e BACKUP_ARCHIVE_PASSWORD:\n' "$numero"
    printf '       grep -E "^(APP_KEY|BACKUP_ARCHIVE_PASSWORD)=" %s/.env\n' "$SITO"
}

# --- Azioni -----------------------------------------------------------------------------------

case $AZIONE in
    apri)
        installato || errore "il sito non è ancora installato: lancia prima scripts/hosting/pubblica.sh"
        passo "Apertura del sito"
        apri_sito
        controlli
        ;;
    chiudi)
        installato || errore "il sito non è ancora installato: lancia prima scripts/hosting/pubblica.sh"
        passo "Chiusura per manutenzione"
        chiudi_sito
        ;;
    stato)
        installato || errore "il sito non è ancora installato: lancia scripts/hosting/pubblica.sh"
        controlli
        da_fare_nel_pannello
        ;;
    pubblica)
        if installato; then
            UC_DA_PUBBLICA=si bash "$SITO/scripts/hosting/aggiorna.sh" ${ALTRE[@]+"${ALTRE[@]}"}
        else
            UC_DA_PUBBLICA=si bash "$SITO/scripts/hosting/installa.sh" ${ALTRE[@]+"${ALTRE[@]}"}
        fi
        controlli
        da_fare_nel_pannello
        ;;
esac

if [[ $AZIONE != chiudi ]]; then
    if chiuso; then
        printf '\n%sIl sito è CHIUSO per manutenzione.%s Caricate foto e testi, aprilo con:\n' "$GIALLO" "$NORMALE"
        printf '       %s/scripts/hosting/pubblica.sh --apri\n' "$SITO"
        link_per_entrare
    else
        printf '\n%sIl sito è APERTO a tutti:%s %s\n' "$VERDE" "$NORMALE" "$(indirizzo)"
    fi
    if [[ $PROBLEMI -gt 0 ]]; then
        printf '\n%sCi sono %s cose DA CORREGGERE: leggile qui sopra.%s\n' "$ROSSO" "$PROBLEMI" "$NORMALE"
        exit 1
    fi
fi
