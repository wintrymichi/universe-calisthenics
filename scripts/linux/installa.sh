#!/usr/bin/env bash
# Installa Universe Calisthenics su un server Linux, con tutte le dipendenze:
# PHP 8.3 con le estensioni, Composer, Node 22, MariaDB (o il MySQL già presente), nginx o Apache,
# certificato HTTPS, cron, firewall e avvio automatico. Si può rilanciare: aggiorna senza perdere dati
# e segreti. Su un server che ospita già altro non toglie pacchetti e non tocca gli altri siti.
#
#   sudo scripts/linux/installa.sh --help
#
# Provato su Ubuntu 22.04 e 24.04, Debian 12 e 13, Rocky Linux 9. Pensato anche per Alma Linux 8 e 9 e Fedora.
# Guida: docs/installazione-automatica.md

set -Eeuo pipefail
umask 022

SORGENTE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
LOG=/var/log/universe-calisthenics-installazione.log
CONFIGURAZIONE=/etc/universe-calisthenics.conf
CREDENZIALI=/root/universe-calisthenics-credenziali.txt
NODE_MAGGIORE=22

# Valori predefiniti, cambiabili con le opzioni.
CARTELLA=/var/www/universe-calisthenics
DOMINIO=""
SERVER_WEB=""
PORTA_HTTP=""
PORTA_HTTPS=""
HTTP_LAN=no
AMBIENTE=""
LETSENCRYPT_EMAIL=""
ADMIN_EMAIL=""
ADMIN_NOME=""
ADMIN_COGNOME=""
MAIL_HOST=""
MAIL_PORTA=587
MAIL_UTENTE=""
MAIL_PASSWORD=""
MAIL_PASSWORD_FILE=""
MAIL_MITTENTE=""
AVVIO_AUTOMATICO=si
FIREWALL=si
INTERATTIVO=si
CARTELLA_BACKUP=/var/backups/universe-calisthenics

aiuto() {
    cat <<'TESTO'
Uso: sudo scripts/linux/installa.sh [opzioni]

Senza opzioni installa il sito in HTTPS (certificato autofirmato) su questo server, usando come
indirizzo il primo IP della macchina. Usa il server web e il database che ci sono già (Apache o nginx,
MySQL o MariaDB); se mancano installa nginx e MariaDB.

  --dominio NOME            Nome o IP del sito (es. universecalisthenics.ch o 192.168.1.20)
  --letsencrypt EMAIL       Certificato gratuito Let's Encrypt per --dominio (serve un dominio
                            pubblico che punta a questo server, porte 80 e 443 aperte)
  --http-lan                Niente HTTPS: solo per prove in una rete locale (APP_ENV=staging,
                            ALLOW_HTTP_LAN=true). Mai su un server raggiungibile da Internet.
  --ambiente NOME           production (predefinito) o staging. Con --http-lan è sempre staging.
  --server nginx|apache     Server web (predefinito: quello già presente, altrimenti nginx)
  --porta-http NUMERO       Porta HTTP (predefinita: 80). Utile se la 80 è già usata da un altro
                            programma, per esempio --porta-http 8080
  --porta-https NUMERO      Porta HTTPS (predefinita: 443), per esempio --porta-https 8443
  --cartella PERCORSO       Dove installare il sito (predefinito: /var/www/universe-calisthenics)
  --admin-email EMAIL       Crea il primo amministratore (con --admin-nome e --admin-cognome)
  --admin-nome NOME
  --admin-cognome COGNOME
  --mail-host HOST          Server SMTP per le email (senza, le email finiscono nel log)
  --mail-porta PORTA        Predefinita: 587
  --mail-utente UTENTE
  --mail-password-file FILE File con la password SMTP (senza, se serve la chiede lo script)
  --mail-mittente EMAIL     Es. noreply@universecalisthenics.ch
  --senza-avvio-automatico  Il sito non riparte da solo all'accensione del server
                            (si cambia dopo con scripts/linux/servizi.sh avvio-automatico)
  --senza-firewall          Non aprire le porte nel firewall (ufw o firewalld)
  --si                      Nessuna domanda: usa i valori predefiniti
  --help                    Questo aiuto
TESTO
}

# --- Messaggi ---------------------------------------------------------------------------------

if [[ -t 1 ]]; then
    VERDE=$'\e[32m'; GIALLO=$'\e[33m'; ROSSO=$'\e[31m'; GRASSETTO=$'\e[1m'; NORMALE=$'\e[0m'
else
    VERDE=""; GIALLO=""; ROSSO=""; GRASSETTO=""; NORMALE=""
fi

passo() { printf '\n%s==> %s%s\n' "$GRASSETTO" "$*" "$NORMALE"; }
info() { printf '    %s\n' "$*"; }
avviso() { printf '%s    ATTENZIONE: %s%s\n' "$GIALLO" "$*" "$NORMALE"; }
errore() { printf '%sERRORE: %s%s\n' "$ROSSO" "$*" "$NORMALE" >&2; exit 1; }

in_caso_di_errore() {
    local codice=$? riga=$1
    # Con set -E anche le subshell ereditano la trappola: il messaggio lo scrive solo lo script principale.
    [[ $BASH_SUBSHELL -eq 0 ]] || exit "$codice"
    printf '\n%sInstallazione interrotta (riga %s, codice %s). Dettagli in %s%s\n' "$ROSSO" "$riga" "$codice" "$LOG" "$NORMALE" >&2
    printf 'Si può rilanciare lo script dopo aver corretto il problema: riprende da dove serve.\n' >&2
    exit "$codice"
}

# --- Opzioni ----------------------------------------------------------------------------------

valore() {
    [[ $# -ge 2 && -n "$2" && "$2" != --* ]] || errore "manca il valore di $1 (vedi --help)"
    printf '%s' "$2"
}

# Le opzioni che descrivono il sito si salvano: scripts/linux/aggiorna.sh rilancia lo script con le stesse.
# Amministratore e posta no (servono una volta sola e restano nel .env).
OPZIONI_SALVATE=()
salva_opzione() { OPZIONI_SALVATE+=("$@"); }

while [[ $# -gt 0 ]]; do
    case "$1" in
        --dominio|--letsencrypt|--ambiente|--server|--porta-http|--porta-https|--cartella)
            [[ $# -ge 2 ]] && salva_opzione "$1" "$2" ;;&
        --http-lan|--senza-avvio-automatico|--senza-firewall) salva_opzione "$1" ;;&
        --dominio) DOMINIO=$(valore "$@"); shift ;;
        --letsencrypt) LETSENCRYPT_EMAIL=$(valore "$@"); shift ;;
        --http-lan) HTTP_LAN=si ;;
        --ambiente) AMBIENTE=$(valore "$@"); shift ;;
        --server) SERVER_WEB=$(valore "$@"); shift ;;
        --porta-http) PORTA_HTTP=$(valore "$@"); shift ;;
        --porta-https) PORTA_HTTPS=$(valore "$@"); shift ;;
        --cartella) CARTELLA=$(valore "$@"); shift ;;
        --admin-email) ADMIN_EMAIL=$(valore "$@"); shift ;;
        --admin-nome) ADMIN_NOME=$(valore "$@"); shift ;;
        --admin-cognome) ADMIN_COGNOME=$(valore "$@"); shift ;;
        --mail-host) MAIL_HOST=$(valore "$@"); shift ;;
        --mail-porta) MAIL_PORTA=$(valore "$@"); shift ;;
        --mail-utente) MAIL_UTENTE=$(valore "$@"); shift ;;
        --mail-password-file) MAIL_PASSWORD_FILE=$(valore "$@"); shift ;;
        --mail-mittente) MAIL_MITTENTE=$(valore "$@"); shift ;;
        --senza-avvio-automatico) AVVIO_AUTOMATICO=no ;;
        --senza-firewall) FIREWALL=no ;;
        --si|-y) INTERATTIVO=no ;;
        --help|-h|--aiuto) aiuto; exit 0 ;;
        *) errore "opzione sconosciuta: $1 (vedi --help)" ;;
    esac
    shift
done

[[ $EUID -eq 0 ]] || errore "lancia lo script come root: sudo $0 [opzioni]"
[[ -t 0 ]] || INTERATTIVO=no

case "$SERVER_WEB" in ''|nginx|apache) ;; *) errore "--server deve essere nginx o apache" ;; esac
for porta in "$PORTA_HTTP" "$PORTA_HTTPS"; do
    [[ -z "$porta" ]] || { [[ "$porta" =~ ^[0-9]+$ ]] && (( porta >= 1 && porta <= 65535 )); } \
        || errore "porta non valida: $porta"
done
PORTA_HTTP=${PORTA_HTTP:-80}
PORTA_HTTPS=${PORTA_HTTPS:-443}
[[ $PORTA_HTTP != "$PORTA_HTTPS" ]] || errore "--porta-http e --porta-https devono essere diverse"

# La password SMTP non passa mai dalla riga di comando (finirebbe nella cronologia e nel registro di sudo).
if [[ -n "$MAIL_PASSWORD_FILE" ]]; then
    [[ -r "$MAIL_PASSWORD_FILE" ]] || errore "non riesco a leggere $MAIL_PASSWORD_FILE"
    IFS= read -r MAIL_PASSWORD <"$MAIL_PASSWORD_FILE" || true
elif [[ -n "$MAIL_HOST" && -n "$MAIL_UTENTE" && $INTERATTIVO == si ]]; then
    IFS= read -rs -p "Password SMTP di $MAIL_UTENTE: " MAIL_PASSWORD
    echo
fi

if [[ -z "$AMBIENTE" ]]; then
    if [[ $HTTP_LAN == si ]]; then AMBIENTE=staging; else AMBIENTE=production; fi
fi
case "$AMBIENTE" in production|staging) ;; *) errore "--ambiente deve essere production o staging" ;; esac

# L'HTTP senza certificato non deve mai indebolire il sito vero.
if [[ $HTTP_LAN == si && $AMBIENTE == production ]]; then
    errore "--http-lan non si può usare con --ambiente production: serve solo per prove in rete locale"
fi
if [[ $HTTP_LAN == si && -n "$LETSENCRYPT_EMAIL" ]]; then
    errore "--http-lan e --letsencrypt non vanno insieme"
fi
if [[ -n "$LETSENCRYPT_EMAIL" && -z "$DOMINIO" ]]; then
    errore "--letsencrypt richiede --dominio"
fi
if [[ -n "$LETSENCRYPT_EMAIL" && $PORTA_HTTP != 80 ]]; then
    errore "--letsencrypt richiede la porta 80: Let's Encrypt controlla il dominio solo lì"
fi
if [[ -n "$ADMIN_EMAIL" && ( -z "$ADMIN_NOME" || -z "$ADMIN_COGNOME" ) ]]; then
    errore "con --admin-email servono anche --admin-nome e --admin-cognome"
fi
[[ -f "$SORGENTE/artisan" && -f "$SORGENTE/composer.json" ]] || errore "lo script deve stare in scripts/linux dentro il progetto"
[[ "$CARTELLA" == /* ]] || errore "--cartella deve essere un percorso assoluto"

touch "$LOG"
chmod 600 "$LOG"
exec > >(tee -a "$LOG") 2>&1
trap 'in_caso_di_errore $LINENO' ERR

printf '\n%sUniverse Calisthenics: installazione del %s%s\n' "$GRASSETTO" "$(date '+%d.%m.%Y %H:%M')" "$NORMALE"

# --- Utilità ----------------------------------------------------------------------------------

casuale() {
    # Lettere e numeri: nessun carattere che dia problemi nel .env, in SQL o nella shell.
    tr -dc 'A-Za-z0-9' </dev/urandom | head -c "${1:-32}" || true
}

systemd_attivo() { [[ -d /run/systemd/system ]]; }

servizio() {
    # servizio start|restart|reload|enable|disable NOME
    local azione=$1 nome=$2
    if systemd_attivo; then
        case "$azione" in
            enable|disable) systemctl "$azione" --quiet "$nome" ;;
            *) systemctl "$azione" "$nome" ;;
        esac
    elif [[ $azione == enable || $azione == disable ]]; then
        : # Senza systemd (per esempio in un container) l'avvio automatico non si gestisce da qui.
    elif [[ $azione == stop ]]; then
        service "$nome" stop >/dev/null 2>&1 || true
    elif command -v service >/dev/null && service "$nome" "$azione" >/dev/null 2>&1; then
        :
    else
        avvia_senza_systemd "$nome" "$azione"
    fi
}

avvia_senza_systemd() {
    # Solo nei container senza systemd: si lanciano i programmi direttamente.
    local nome=$1 azione=$2
    case "$nome" in
        mariadb)
            if ! mariadb-admin ping >/dev/null 2>&1; then
                mkdir -p /run/mariadb /run/mysqld && chown mysql:mysql /run/mariadb /run/mysqld 2>/dev/null || true
                [[ -d /var/lib/mysql/mysql ]] || mariadb-install-db --user=mysql >/dev/null
                (mariadbd-safe >/dev/null 2>&1 || mysqld_safe >/dev/null 2>&1) &
                for _ in $(seq 1 30); do mariadb-admin ping >/dev/null 2>&1 && break; sleep 1; done
            fi ;;
        php*-fpm)
            mkdir -p /run/php /run/php-fpm
            pkill -f 'php-fpm: master' 2>/dev/null || true
            "$(command -v "php-fpm$PHP_VERSIONE" || command -v php-fpm)" ;;
        nginx) nginx -t >/dev/null && { nginx -s reload 2>/dev/null || nginx; } ;;
        httpd) httpd -k restart 2>/dev/null || httpd ;;
        apache2) apachectl -k restart 2>/dev/null || apachectl start ;;
        crond) pgrep -x crond >/dev/null || crond ;;
        cron) pgrep -x cron >/dev/null || cron ;;
        *) avviso "non so avviare $nome senza systemd" ;;
    esac
}

# Legge un valore dal .env, senza virgolette.
env_leggi() {
    local file=$1 chiave=$2 riga
    riga=$(grep -E "^${chiave}=" "$file" 2>/dev/null | tail -n1 || true)
    riga=${riga#*=}
    riga=${riga%\"}; riga=${riga#\"}
    riga=${riga%\'}; riga=${riga#\'}
    printf '%s' "$riga"
}

# Scrive (o aggiunge) un valore nel .env. Tra apici singoli il valore resta com'è (anche con $ o #).
env_scrivi() {
    local file=$1 chiave=$2 valore=$3 riga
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
        $file = $argv[1];
        $chiave = getenv("CHIAVE");
        $riga = getenv("RIGA");
        $righe = file($file, FILE_IGNORE_NEW_LINES);
        $trovata = false;
        foreach ($righe as $i => $r) {
            if (str_starts_with($r, $chiave."=")) { $righe[$i] = $riga; $trovata = true; }
        }
        if (! $trovata) { $righe[] = $riga; }
        file_put_contents($file, implode("\n", $righe)."\n");
    ' "$file"
}

scarica() {
    # scarica URL DESTINAZIONE: con tentativi ripetuti, solo HTTPS.
    curl --proto '=https' --tlsv1.2 -fsSL --retry 4 --retry-delay 2 -o "$2" "$1"
}

artisan() {
    (cd "$CARTELLA" && runuser -u "$UTENTE_WEB" -- "$PHP" artisan "$@")
}

# --- Sistema operativo ------------------------------------------------------------------------

passo "Controllo del sistema"

[[ -r /etc/os-release ]] || errore "sistema non riconosciuto (manca /etc/os-release)"
# shellcheck disable=SC1091
. /etc/os-release
DISTRO_ID=${ID:-}
DISTRO_SIMILI=" ${ID_LIKE:-} "
DISTRO_VERSIONE=${VERSION_ID:-}
DISTRO_NOME=${VERSION_CODENAME:-}

if [[ $DISTRO_ID == debian || $DISTRO_ID == ubuntu || $DISTRO_SIMILI == *" debian "* || $DISTRO_SIMILI == *" ubuntu "* ]]; then
    FAMIGLIA=debian
elif [[ $DISTRO_ID == fedora ]]; then
    FAMIGLIA=fedora
elif [[ $DISTRO_SIMILI == *" rhel "* || $DISTRO_SIMILI == *" fedora "* || $DISTRO_ID == rhel ]]; then
    FAMIGLIA=rhel
else
    errore "sistema non supportato: ${PRETTY_NAME:-$DISTRO_ID}. Supportati: Debian, Ubuntu, Fedora, Rocky/Alma Linux."
fi

case "$(uname -m)" in
    x86_64) ARCHITETTURA=x64 ;;
    aarch64|arm64) ARCHITETTURA=arm64 ;;
    *) errore "processore non supportato: $(uname -m)" ;;
esac

info "Sistema: ${PRETTY_NAME:-$DISTRO_ID} ($ARCHITETTURA)"
info "Progetto: $SORGENTE -> $CARTELLA"

if [[ -z "$DOMINIO" ]]; then
    DOMINIO=$(hostname -I 2>/dev/null | tr ' ' '\n' | grep -E '^[0-9]+\.[0-9]+\.[0-9]+\.[0-9]+$' | grep -v '^127\.' | head -n1 || true)
    DOMINIO=${DOMINIO:-localhost}
    info "Indirizzo del sito: $DOMINIO (cambialo con --dominio)"
fi
[[ "$DOMINIO" =~ ^[A-Za-z0-9.-]+$ ]] || errore "--dominio non valido: $DOMINIO"

if [[ $DOMINIO =~ ^[0-9.]+$ ]]; then DOMINIO_IP=si; else DOMINIO_IP=no; fi
# ":8443" quando la porta non è quella normale, altrimenti niente.
SUFFISSO_HTTP=""; [[ $PORTA_HTTP == 80 ]] || SUFFISSO_HTTP=":$PORTA_HTTP"
SUFFISSO_HTTPS=""; [[ $PORTA_HTTPS == 443 ]] || SUFFISSO_HTTPS=":$PORTA_HTTPS"
if [[ $HTTP_LAN == si ]]; then
    URL_SITO="http://$DOMINIO$SUFFISSO_HTTP"
    avviso "modalità HTTP per la rete locale: il traffico non è cifrato. Solo per prove."
else
    URL_SITO="https://$DOMINIO$SUFFISSO_HTTPS"
fi

# --- Pacchetti di sistema ---------------------------------------------------------------------

passo "Pacchetti di base"

if [[ $FAMIGLIA == debian ]]; then
    export DEBIAN_FRONTEND=noninteractive
    # --no-remove: se un pacchetto ne dovesse togliere un altro (per esempio MariaDB al posto di MySQL),
    # apt si ferma invece di toglierlo. Sul server può esserci altro che lo usa.
    APT=(apt-get install -y -q --no-remove)
    # Il PPA ondrej/php esiste solo fino a Ubuntu 24.04: aggiunto su versioni più recenti (lo faceva una
    # versione precedente dello script) fa fallire ogni apt-get update.
    if [[ $DISTRO_ID == ubuntu && $DISTRO_NOME != jammy && $DISTRO_NOME != noble ]]; then
        rm -f /etc/apt/sources.list.d/ondrej-ubuntu-php-*
    fi
    apt-get update -q
    "${APT[@]}" ca-certificates curl gnupg unzip git rsync openssl xz-utils cron lsb-release procps iproute2
else
    DNF=(dnf -y -q)
    # curl c'è quasi sempre (anche come curl-minimal, che va in conflitto con il pacchetto curl).
    "${DNF[@]}" install ca-certificates unzip git rsync openssl xz tar cronie procps-ng findutils iproute
    command -v curl >/dev/null || "${DNF[@]}" install curl
fi

# --- Programmi già presenti -------------------------------------------------------------------

passo "Programmi già presenti sul server"

pacchetto_installato() {
    if [[ $FAMIGLIA == debian ]]; then
        # dpkg-query esce con errore se uno dei nomi non esiste: conta solo quello che stampa.
        { dpkg-query -W -f='${Status}\n' "$@" 2>/dev/null || true; } | grep '^install ok installed' >/dev/null
    else
        local nome
        for nome in "$@"; do rpm -q "$nome" >/dev/null 2>&1 && return 0; done
        return 1
    fi
}

# Nome del programma in ascolto su una porta TCP (vuoto se è libera).
chi_ascolta() {
    { ss -ltnpH "sport = :$1" 2>/dev/null || true; } | sed -n 's/.*users:(("\([^"]*\)".*/\1/p' | head -n1
}

# Siti dell'altro software già configurati in nginx o Apache, oltre a questo e alle pagine di benvenuto.
altri_siti() {
    local server=$1 file nome n=0
    local -a file_siti
    if [[ $server == nginx ]]; then
        file_siti=(/etc/nginx/sites-enabled/* /etc/nginx/conf.d/*.conf)
    else
        file_siti=(/etc/apache2/sites-enabled/* /etc/httpd/conf.d/*.conf)
    fi
    for file in "${file_siti[@]}"; do
        [[ -e $file ]] || continue
        nome=$(basename "$file")
        [[ $nome == universe-calisthenics.conf ]] && continue
        if [[ $server == nginx ]]; then
            grep -E '^\s*server\s*\{' "$file" >/dev/null || continue
        else
            grep -i '<VirtualHost' "$file" >/dev/null || continue
        fi
        case "$nome" in
            default|000-default.conf|default-ssl.conf|ssl.conf|welcome.conf)
                # Il sito predefinito conta solo se in /var/www/html c'è qualcosa oltre alla pagina di benvenuto.
                [[ -n "$(find /var/www/html -mindepth 1 -maxdepth 1 ! -name index.html ! -name index.nginx-debian.html 2>/dev/null | head -n1)" ]] || continue ;;
        esac
        n=$((n + 1))
    done
    if [[ $server == apache ]]; then
        # Anche le applicazioni pubblicate senza un VirtualHost proprio (phpMyAdmin, Alias, ProxyPass) usano Apache.
        for file in /etc/apache2/conf-enabled/*.conf /etc/httpd/conf.d/*.conf; do
            [[ -e $file ]] || continue
            case "$(basename "$file")" in
                universe-calisthenics*|charset.conf|localized-error-pages.conf|other-vhosts-access-log.conf|security.conf \
                    |serve-cgi-bin.conf|javascript-common.conf|php*-fpm.conf|php.conf|autoindex.conf|userdir.conf|welcome.conf|ssl.conf)
                    continue ;;
            esac
            grep -i '<VirtualHost' "$file" >/dev/null && continue  # già contato sopra
            grep -iE '^\s*(Alias|AliasMatch|ScriptAlias|ProxyPass|ProxyPassMatch|RewriteRule|<Directory|<Location)' "$file" >/dev/null || continue
            n=$((n + 1))
        done
    fi
    echo "$n"
}

# Database: si usa quello che c'è. MySQL non va mai sostituito da MariaDB (i dati non sono compatibili).
if pacchetto_installato 'mysql-server-core*' 'percona-server-server*' mysql-server mysql-community-server; then
    DB_MOTORE=mysql
    DB_CLI=mysql
    DB_ADMIN=mysqladmin
    if [[ $FAMIGLIA == debian ]]; then SERVIZIO_DB=mysql; else SERVIZIO_DB=mysqld; fi
    DB_CONDIVISO=si
    info "database: MySQL già installato, lo uso (un database e un utente in più, nient'altro)"
else
    DB_MOTORE=mariadb
    DB_CLI=mariadb
    DB_ADMIN=mariadb-admin
    SERVIZIO_DB=mariadb
    if pacchetto_installato mariadb-server; then
        info "database: MariaDB già installato, lo uso"
        # Condiviso se c'è già qualche database oltre a quelli di sistema e a quello del sito.
        DB_CONDIVISO=no
        if mariadb -N -B -e 'SHOW DATABASES' 2>/dev/null \
            | grep -v -E '^(information_schema|mysql|performance_schema|sys|universe_calisthenics)$' | grep . >/dev/null; then
            DB_CONDIVISO=si
        fi
    elif [[ -f /var/lib/mysql/mysql.ibd ]]; then
        # Dati di MySQL 8 senza MySQL installato (per esempio tolto da apt): MariaDB non li legge, e chi li usava
        # resterebbe senza database. Si reinstalla MySQL, che riprende i suoi dati, e il sito usa quello.
        info "database: in /var/lib/mysql ci sono dati di MySQL ma MySQL non è installato: lo reinstallo"
        if [[ $FAMIGLIA == debian ]] && apt-cache show mysql-server 2>/dev/null | grep '^Depends:.*mysql-server-' >/dev/null; then
            # MySQL va in conflitto con i pacchetti di MariaDB rimasti (client, server-core, ...): apt li deve togliere,
            # ma solo quelli. I dati di MariaDB (/var/lib/mariadb) e la sua configurazione restano.
            rimossi=$(apt-get install -s mysql-server 2>/dev/null | sed -n 's/^Remv \([^ ]*\).*/\1/p')
            estranei=$(grep -v -E '^(lib)?mariadb' <<<"$rimossi" || true)
            [[ -z "$estranei" ]] || errore "per reinstallare MySQL apt toglierebbe anche: $(echo $estranei). Installa mysql-server a mano e rilancia"
            [[ -z "$rimossi" ]] || info "tolgo i pacchetti di MariaDB rimasti, che impediscono di installare MySQL: $(echo $rimossi)"
            # Già durante l'installazione mysql-server prova ad avviare mysqld: se my.cnf punta ancora a MariaDB
            # (stessa priorità di mysql.cnf) legge opzioni che MySQL 8.4 rifiuta e apt fallisce.
            if update-alternatives --query my.cnf 2>/dev/null | grep -q '^Value: /etc/mysql/mariadb.cnf$' \
                && [[ -f /etc/mysql/my.cnf.fallback ]]; then
                update-alternatives --set my.cnf /etc/mysql/my.cnf.fallback
            fi
            apt-get install -y -q mysql-server
            # Se my.cnf punta ancora alla configurazione di MariaDB, MySQL 8.4 la rifiuta (expire_logs_days) e non parte.
            if [[ -f /etc/mysql/mysql.cnf ]] && ! update-alternatives --query my.cnf 2>/dev/null | grep -q '^Value: /etc/mysql/mysql.cnf$'; then
                update-alternatives --set my.cnf /etc/mysql/mysql.cnf
            fi
            mysqld --validate-config --user=mysql \
                || errore "MySQL è installato ma la sua configurazione non è valida (vedi sopra): sistema /etc/mysql/my.cnf e rilancia"
        elif [[ $FAMIGLIA != debian ]] && dnf -q list --available mysql-server >/dev/null 2>&1; then
            "${DNF[@]}" install mysql-server
        else
            errore "in /var/lib/mysql ci sono i dati di MySQL 8, ma MySQL non è installato e non lo trovo nei pacchetti: reinstallalo e rilancia"
        fi
        DB_MOTORE=mysql
        DB_CLI=mysql
        DB_ADMIN=mysqladmin
        if [[ $FAMIGLIA == debian ]]; then SERVIZIO_DB=mysql; else SERVIZIO_DB=mysqld; fi
        DB_CONDIVISO=si
    else
        DB_CONDIVISO=no
        occupata=$(chi_ascolta 3306)
        if [[ -n "$occupata" ]]; then
            errore "la porta 3306 del database è già usata da $occupata (forse un container): lo script non sa ancora usare un database esterno"
        fi
        info "database: installo MariaDB"
    fi
fi

# Server web: quello che risponde già sulle porte, altrimenti quello installato, altrimenti nginx.
ASCOLTO_HTTP=$(chi_ascolta "$PORTA_HTTP")
ASCOLTO_HTTPS=""
[[ $HTTP_LAN == si ]] || ASCOLTO_HTTPS=$(chi_ascolta "$PORTA_HTTPS")
SERVER_PRECEDENTE=""
PHP_CONDIVISO_PRECEDENTE=""
if [[ -r $CONFIGURAZIONE ]]; then
    SERVER_PRECEDENTE=$(sed -n 's/^SERVER_WEB_SCELTO=//p' "$CONFIGURAZIONE")
    PHP_CONDIVISO_PRECEDENTE=$(sed -n 's/^PHP_CONDIVISO=//p' "$CONFIGURAZIONE")
fi
if [[ -z "$SERVER_WEB" ]]; then
    case " $ASCOLTO_HTTP $ASCOLTO_HTTPS " in
        *" apache2 "*|*" httpd "*) SERVER_WEB=apache ;;
        *" nginx "*) SERVER_WEB=nginx ;;
        *)
            # Un Apache installato ma spento non conta: di solito è rimasto da un pacchetto (per esempio mod_php)
            # e ascolterebbe comunque sulla 80.
            if [[ -n "$SERVER_PRECEDENTE" ]]; then SERVER_WEB=$SERVER_PRECEDENTE
            elif pgrep -x apache2 >/dev/null || pgrep -x httpd >/dev/null; then SERVER_WEB=apache
            else SERVER_WEB=nginx
            fi ;;
    esac
fi
info "server web: $SERVER_WEB"

# Apache ascolta sempre sulla 80 (ports.conf) e, con il modulo ssl, sulla 443 (anche se il sito usa altre porte):
# se una delle due è di un altro programma, Apache non riparte e si fermerebbero anche gli altri suoi siti.
if [[ $SERVER_WEB == apache ]]; then
    porte_apache=(80)
    if [[ $HTTP_LAN == no || -e /etc/apache2/mods-enabled/ssl.load ]] || pacchetto_installato mod_ssl; then porte_apache+=(443); fi
    for porta in "${porte_apache[@]}"; do
        programma=$(chi_ascolta "$porta")
        if [[ -n "$programma" && $programma != apache2 && $programma != httpd ]]; then
            errore "la porta $porta è usata da $programma e Apache ci ascolta sempre: usa --server nginx con --porta-http e --porta-https"
        fi
    done
fi

# Le porte devono essere libere o già del server web scelto (o del server che lo script sta sostituendo).
for coppia in "$PORTA_HTTP:$ASCOLTO_HTTP" "$PORTA_HTTPS:$ASCOLTO_HTTPS"; do
    porta=${coppia%%:*}; programma=${coppia#*:}
    [[ -n "$programma" ]] || continue
    case "$programma" in
        nginx) [[ $SERVER_WEB == nginx || $SERVER_PRECEDENTE == nginx ]] && continue ;;
        apache2|httpd) [[ $SERVER_WEB == apache || $SERVER_PRECEDENTE == apache ]] && continue ;;
    esac
    errore "la porta $porta è già usata da $programma. Lascialo com'è e scegli altre porte per il sito, per esempio: --porta-http 8080 --porta-https 8443"
done

# Se il server web ospita già altri siti, lo script aggiunge il suo e non tocca il resto.
WEB_CONDIVISO=no
[[ "$(altri_siti "$SERVER_WEB")" -gt 0 ]] && WEB_CONDIVISO=si
if [[ $WEB_CONDIVISO == si ]]; then
    info "$SERVER_WEB ospita già altri siti: aggiungo solo questo, senza cambiare gli altri"
    # Con un indirizzo IP sulle porte normali il sito prenderebbe il posto di quello che risponde a quell'IP.
    if [[ $DOMINIO_IP == si ]] && { [[ $PORTA_HTTP == 80 ]] || [[ $HTTP_LAN == no && $PORTA_HTTPS == 443 ]]; }; then
        errore "con un indirizzo IP il sito coprirebbe gli altri siti di $SERVER_WEB. Usa un nome (--dominio) oppure altre porte, per esempio: --porta-http 8080 --porta-https 8443"
    fi
fi

# --- Pacchetti di sistema ---------------------------------------------------------------------

passo "Pacchetti di sistema (PHP, database, server web)"

installa_debian() {
    PHP_VERSIONE=""
    for versione in 8.3 8.4; do
        if apt-cache show "php${versione}-fpm" >/dev/null 2>&1; then PHP_VERSIONE=$versione; break; fi
    done

    if [[ -z "$PHP_VERSIONE" ]]; then
        info "PHP 8.3 non è nei pacchetti del sistema: aggiungo il repository di Ondřej Surý"
        if grep -rs 'packages.sury.org/php' /etc/apt/sources.list /etc/apt/sources.list.d/ >/dev/null; then
            errore "il repository packages.sury.org/php c'è già ma non ha PHP 8.3 per ${DISTRO_NOME}: controlla le sorgenti di apt"
        elif [[ $DISTRO_ID == ubuntu && ( $DISTRO_NOME == jammy || $DISTRO_NOME == noble ) ]]; then
            # Per Ubuntu 22.04 e 24.04 il repository di Ondřej Surý è ancora il PPA; dalle versioni dopo è packages.sury.org.
            "${APT[@]}" software-properties-common
            add-apt-repository -y ppa:ondrej/php
        else
            # Senza questo controllo una versione che sury non ha lascerebbe una sorgente rotta e apt bloccato.
            curl --proto '=https' -fsI "https://packages.sury.org/php/dists/${DISTRO_NOME}/Release" >/dev/null \
                || errore "PHP 8.3 non c'è per ${DISTRO_ID} ${DISTRO_VERSIONE} (${DISTRO_NOME}), né nel sistema né su packages.sury.org"
            # Cartella temporanea propria: un file con lo stesso nome lasciato in /tmp da un altro utente
            # non è sovrascrivibile neanche da root (fs.protected_regular) e curl fallisce con codice 23.
            temporanea=$(mktemp -d)
            scarica https://packages.sury.org/debsuryorg-archive-keyring.deb "$temporanea/debsuryorg-archive-keyring.deb"
            dpkg -i "$temporanea/debsuryorg-archive-keyring.deb"
            rm -rf "$temporanea"
            echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${DISTRO_NOME} main" \
                > /etc/apt/sources.list.d/php-sury.list
        fi
        apt-get update -q
        PHP_VERSIONE=8.3
    fi

    local v=$PHP_VERSIONE
    # PHP-FPM che c'era già serve anche ad altre applicazioni: il sito usa un suo pool e non lo ferma mai.
    if [[ -n "$PHP_CONDIVISO_PRECEDENTE" ]]; then PHP_CONDIVISO=$PHP_CONDIVISO_PRECEDENTE
    elif pacchetto_installato "php${v}-fpm"; then PHP_CONDIVISO=si
    else PHP_CONDIVISO=no
    fi
    local pacchetti=("php${v}-fpm" "php${v}-cli" "php${v}-common" "php${v}-curl" "php${v}-gd" "php${v}-mbstring"
        "php${v}-mysql" "php${v}-xml" "php${v}-zip" "php${v}-sqlite3" "php${v}-opcache" "php${v}-readline")
    [[ $DB_MOTORE == mariadb ]] && pacchetti+=(mariadb-server mariadb-client)
    if [[ $SERVER_WEB == nginx ]]; then pacchetti+=(nginx); else pacchetti+=(apache2); fi
    [[ -n "$LETSENCRYPT_EMAIL" ]] && pacchetti+=(certbot)
    "${APT[@]}" --no-install-recommends "${pacchetti[@]}" \
        || errore "apt non è riuscito a installare i pacchetti senza toglierne altri: leggi qui sopra quali sono in conflitto"

    # Il comando "php" può essere un'altra versione (per esempio la 8.5 di un altro programma): si usa sempre la stessa di PHP-FPM.
    PHP="/usr/bin/php${v}"
    UTENTE_SERVER=www-data
    SERVIZIO_PHP="php${v}-fpm"
    SOCKET_PHP=/run/php/universe-calisthenics.sock
    POOL_PHP="/etc/php/${v}/fpm/pool.d/universe-calisthenics.conf"
    SERVIZIO_CRON=cron
    if [[ $SERVER_WEB == nginx ]]; then SERVIZIO_WEB=nginx; else SERVIZIO_WEB=apache2; fi
}

installa_rhel() {
    if [[ $FAMIGLIA == rhel ]]; then
        local maggiore=${DISTRO_VERSIONE%%.*}
        if ! rpm -q epel-release >/dev/null 2>&1; then
            "${DNF[@]}" install epel-release 2>/dev/null \
                || "${DNF[@]}" install "https://dl.fedoraproject.org/pub/epel/epel-release-latest-${maggiore}.noarch.rpm"
        fi
        if [[ $maggiore == 8 || $maggiore == 9 ]]; then
            # Il PHP 8.3 del sistema non ha l'estensione sodium (serve per la 2FA): si usa il repository Remi.
            info "PHP 8.3 dal repository Remi"
            rpm -q remi-release >/dev/null 2>&1 \
                || "${DNF[@]}" install "https://rpms.remirepo.net/enterprise/remi-release-${maggiore}.rpm"
            if ! dnf module list --enabled php 2>/dev/null | grep 'remi-8.3' >/dev/null; then
                "${DNF[@]}" module reset php
                "${DNF[@]}" module enable php:remi-8.3
            fi
        fi
    fi

    if [[ -n "$PHP_CONDIVISO_PRECEDENTE" ]]; then PHP_CONDIVISO=$PHP_CONDIVISO_PRECEDENTE
    elif pacchetto_installato php-fpm; then PHP_CONDIVISO=si
    else PHP_CONDIVISO=no
    fi
    local pacchetti=(php-fpm php-cli php-common php-gd php-mbstring php-mysqlnd php-pdo php-xml php-sodium
        php-opcache php-process php-pecl-zip policycoreutils-python-utils)
    [[ $DB_MOTORE == mariadb ]] && pacchetti+=(mariadb-server mariadb)
    if [[ $SERVER_WEB == nginx ]]; then
        pacchetti+=(nginx)
    else
        pacchetti+=(httpd)
        [[ $HTTP_LAN == si ]] || pacchetti+=(mod_ssl)
    fi
    [[ -n "$LETSENCRYPT_EMAIL" ]] && pacchetti+=(certbot)
    # Senza --allowerasing dnf non toglie mai pacchetti già installati.
    "${DNF[@]}" install "${pacchetti[@]}"

    PHP=php
    PHP_VERSIONE=$("$PHP" -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')
    if [[ $SERVER_WEB == nginx ]]; then UTENTE_SERVER=nginx; else UTENTE_SERVER=apache; fi
    SERVIZIO_PHP=php-fpm
    SOCKET_PHP=/run/php-fpm/universe-calisthenics.sock
    POOL_PHP=/etc/php-fpm.d/universe-calisthenics.conf
    SERVIZIO_CRON=crond
    if [[ $SERVER_WEB == nginx ]]; then SERVIZIO_WEB=nginx; else SERVIZIO_WEB=httpd; fi
}

if [[ $FAMIGLIA == debian ]]; then installa_debian; else installa_rhel; fi

"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' \
    || errore "serve PHP 8.3 o più recente, c'è $("$PHP" -r 'echo PHP_VERSION;')"
info "PHP $("$PHP" -r 'echo PHP_VERSION;') ($PHP)"

for estensione in ctype curl dom fileinfo filter gd mbstring openssl pdo_mysql session sodium tokenizer xml zip; do
    "$PHP" -r "exit(extension_loaded('$estensione') ? 0 : 1);" || errore "manca l'estensione PHP $estensione"
done
"$PHP" -r 'exit(function_exists("imagewebp") ? 0 : 1);' || errore "la libreria GD di PHP non supporta WebP"

if "$PHP" -r 'exit(defined("PASSWORD_ARGON2ID") ? 0 : 1);'; then
    HASH_DRIVER=argon2id
else
    HASH_DRIVER=bcrypt
    avviso "questo PHP non supporta Argon2id: le password useranno bcrypt (vedi docs/sicurezza.md)"
fi

# Il sito gira con un utente suo, in un pool di PHP-FPM suo: le altre applicazioni del server (anche con
# www-data) non leggono il .env, e le impostazioni di PHP valgono solo per il sito.
UTENTE_WEB=universe-calisthenics
if ! id "$UTENTE_WEB" >/dev/null 2>&1; then
    useradd --system --no-create-home --home-dir /nonexistent --shell "$(command -v nologin || echo /bin/false)" "$UTENTE_WEB"
fi
# Le versioni precedenti dello script mettevano queste impostazioni in tutto PHP.
rm -f /etc/php/*/fpm/conf.d/99-universe-calisthenics.ini /etc/php/*/cli/conf.d/99-universe-calisthenics.ini /etc/php.d/99-universe-calisthenics.ini

# Impostazioni di PHP consigliate in docs/installazione.md.
cat >"$POOL_PHP" <<POOL
; Scritto da scripts/linux/installa.sh: le modifiche a mano si perdono a ogni installazione.
[universe-calisthenics]
user = ${UTENTE_WEB}
group = ${UTENTE_WEB}
listen = ${SOCKET_PHP}
listen.owner = ${UTENTE_SERVER}
listen.group = ${UTENTE_SERVER}
listen.mode = 0660
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 60s
php_admin_value[upload_max_filesize] = 16M
php_admin_value[post_max_size] = 64M
php_admin_value[max_file_uploads] = 20
php_admin_value[memory_limit] = 256M
php_admin_flag[expose_php] = off
php_admin_flag[display_errors] = off
POOL

# --- Node e Composer --------------------------------------------------------------------------

passo "Node $NODE_MAGGIORE (per compilare CSS e JavaScript)"

CARTELLA_NODE=/opt/universe-calisthenics/node
node_versione() { "$1" -e 'process.stdout.write(process.versions.node.split(".")[0])' 2>/dev/null || true; }

if [[ "$(node_versione "$CARTELLA_NODE/bin/node")" == "$NODE_MAGGIORE" ]]; then
    info "già presente: $("$CARTELLA_NODE/bin/node" --version)"
else
    temporanea=$(mktemp -d)
    scarica https://nodejs.org/dist/index.json "$temporanea/index.json"
    VERSIONE_NODE=$("$PHP" -r '
        foreach (json_decode(file_get_contents($argv[1]), true) as $r) {
            if (str_starts_with($r["version"], "v".$argv[2].".")) { echo $r["version"]; break; }
        }' "$temporanea/index.json" "$NODE_MAGGIORE")
    [[ -n "$VERSIONE_NODE" ]] || errore "non trovo Node $NODE_MAGGIORE su nodejs.org"
    archivio="node-${VERSIONE_NODE}-linux-${ARCHITETTURA}.tar.xz"
    scarica "https://nodejs.org/dist/${VERSIONE_NODE}/${archivio}" "$temporanea/$archivio"
    scarica "https://nodejs.org/dist/${VERSIONE_NODE}/SHASUMS256.txt" "$temporanea/SHASUMS256.txt"
    (cd "$temporanea" && grep " ${archivio}\$" SHASUMS256.txt | sha256sum -c --quiet -) \
        || errore "il file di Node scaricato non corrisponde al checksum SHA-256 pubblicato"
    rm -rf "$CARTELLA_NODE"
    mkdir -p "$CARTELLA_NODE"
    tar -xJf "$temporanea/$archivio" -C "$CARTELLA_NODE" --strip-components=1 --no-same-owner
    rm -rf "$temporanea"
    info "installato $VERSIONE_NODE in $CARTELLA_NODE"
fi

# Comandi node e npm per gli aggiornamenti a mano, se nel sistema non ce n'è già un altro.
for comando in node npm npx; do
    # Un link si sostituisce solo se è già nostro (o rotto): un altro Node installato a mano resta.
    if [[ ! -e /usr/local/bin/$comando && ! -L /usr/local/bin/$comando ]] \
        || [[ -L /usr/local/bin/$comando && ( "$(readlink "/usr/local/bin/$comando")" == "$CARTELLA_NODE"/* || ! -e /usr/local/bin/$comando ) ]]; then
        ln -sfn "$CARTELLA_NODE/bin/$comando" "/usr/local/bin/$comando"
    fi
done
export PATH="$CARTELLA_NODE/bin:$PATH"

passo "Composer"

if command -v composer >/dev/null && "$PHP" "$(command -v composer)" --version 2>/dev/null | grep 'Composer version 2' >/dev/null; then
    info "già presente: $("$PHP" "$(command -v composer)" --version 2>/dev/null | head -n1)"
else
    temporanea=$(mktemp -d)
    scarica https://getcomposer.org/installer "$temporanea/composer-setup.php"
    checksum=$(curl -fsSL --retry 4 https://composer.github.io/installer.sig)
    [[ "$("$PHP" -r 'echo hash_file("sha384", $argv[1]);' "$temporanea/composer-setup.php")" == "$checksum" ]] \
        || errore "l'installatore di Composer non corrisponde al checksum pubblicato"
    "$PHP" "$temporanea/composer-setup.php" --quiet --2 --install-dir=/usr/local/bin --filename=composer
    rm -rf "$temporanea"
    info "installato: $("$PHP" /usr/local/bin/composer --version 2>/dev/null | head -n1)"
fi

# Composer e npm non girano come root: gli script dei pacchetti avrebbero tutto il server.
UTENTE_BUILD=universe-build
CASA_BUILD=/var/lib/universe-calisthenics-build
if ! id "$UTENTE_BUILD" >/dev/null 2>&1; then
    useradd --system --home-dir "$CASA_BUILD" --create-home --shell "$(command -v nologin || echo /bin/false)" "$UTENTE_BUILD"
fi
mkdir -p "$CASA_BUILD"
chown "$UTENTE_BUILD:$UTENTE_BUILD" "$CASA_BUILD"
chmod 700 "$CASA_BUILD"

come_build() {
    (cd "$CARTELLA" && runuser -u "$UTENTE_BUILD" -- env HOME="$CASA_BUILD" COMPOSER_HOME="$CASA_BUILD/.composer" \
        COMPOSER_NO_INTERACTION=1 PATH="$CARTELLA_NODE/bin:$PATH" "$@")
}

# --- File del sito ----------------------------------------------------------------------------

passo "File del sito in $CARTELLA"

PRIMA_INSTALLAZIONE=no
[[ -f "$CARTELLA/.env" ]] || PRIMA_INSTALLAZIONE=si

if [[ "$(realpath -m "$CARTELLA")" != "$SORGENTE" ]]; then
    # rsync --delete toglie tutto quello che non è del sito: si va avanti solo se la cartella non c'è, è vuota
    # (o ha solo vendor, copiato per installare senza scaricare i pacchetti) oppure è già di questo sito.
    if [[ -d "$CARTELLA" ]] && [[ -n "$(find "$CARTELLA" -mindepth 1 -maxdepth 1 ! -name vendor -print -quit)" ]]; then
        cartella_nota=no
        [[ -f "$CARTELLA/.universe-calisthenics" ]] && cartella_nota=si
        [[ -r $CONFIGURAZIONE ]] && [[ "$(sed -n 's/^CARTELLA=//p' "$CONFIGURAZIONE")" == "$CARTELLA" ]] && cartella_nota=si
        grep -q '"name": *"universe-calisthenics/sito"' "$CARTELLA/composer.json" 2>/dev/null && cartella_nota=si
        [[ $cartella_nota == si ]] || errore "$CARTELLA esiste già e contiene altri file: scegli un'altra cartella con --cartella"
    fi
    mkdir -p "$CARTELLA"
    # Il codice si aggiorna; .env, allegati, foto, cache e pacchetti già installati restano.
    rsync -a --delete \
        --exclude='/.env' --exclude='/storage/' --exclude='/public/media/' --exclude='/bootstrap/cache/' \
        --exclude='/vendor/' --exclude='/node_modules/' --exclude='/public/build/' --exclude='/public/hot' --exclude='/.windows/' \
        --exclude='/.git/' --exclude='/.universe-calisthenics' "$SORGENTE/" "$CARTELLA/"
    {
        echo "# Cartella del sito Universe Calisthenics, gestita da scripts/linux/installa.sh"
        # Versione installata, per scripts/linux/aggiorna.sh. Il repository è di un altro utente: solo lettura.
        echo "commit=$(git -c safe.directory="$SORGENTE" -C "$SORGENTE" rev-parse HEAD 2>/dev/null || true)"
    } > "$CARTELLA/.universe-calisthenics"
    # La copia del sito non è un repository: si aggiorna rilanciando lo script dalla cartella del progetto.
    rm -rf "$CARTELLA/.git"
    # Struttura delle cartelle scrivibili, senza toccare i file che ci sono già.
    rsync -a --ignore-existing --exclude='*.log' "$SORGENTE/storage/" "$CARTELLA/storage/"
    rsync -a --ignore-existing "$SORGENTE/bootstrap/cache/" "$CARTELLA/bootstrap/cache/"
    mkdir -p "$CARTELLA/public/media"
    cp -f "$SORGENTE/public/media/.htaccess" "$CARTELLA/public/media/.htaccess"
else
    info "installazione nella cartella del progetto"
fi

mkdir -p "$CARTELLA"/storage/{app/private,app/public,framework/cache/data,framework/sessions,framework/views,logs} \
    "$CARTELLA/bootstrap/cache" "$CARTELLA/public/media"
mkdir -p "$CARTELLA/vendor" "$CARTELLA/node_modules" "$CARTELLA/public/build"
# Il codice è di root; .env non passa mai, nemmeno per un attimo, da permessi più larghi.
PROPRI=( \( -path "$CARTELLA/.env" -o -path "$CARTELLA/vendor" -o -path "$CARTELLA/node_modules" -o -path "$CARTELLA/public/build" \) -prune -o )
find "$CARTELLA" "${PROPRI[@]}" -exec chown root:root {} +
find "$CARTELLA" "${PROPRI[@]}" -exec chmod u+rwX,go+rX {} +
chown -R "$UTENTE_BUILD:$UTENTE_BUILD" "$CARTELLA/vendor" "$CARTELLA/node_modules" "$CARTELLA/public/build"
chmod -R u+rwX,go+rX "$CARTELLA/vendor" "$CARTELLA/node_modules" "$CARTELLA/public/build"
chown -R "$UTENTE_WEB:$UTENTE_WEB" "$CARTELLA/storage" "$CARTELLA/bootstrap/cache" "$CARTELLA/public/media"
chmod -R o-rwx "$CARTELLA/storage"
if [[ -f "$CARTELLA/.env" ]]; then
    chown root:"$UTENTE_WEB" "$CARTELLA/.env"
    chmod 640 "$CARTELLA/.env"
fi

# --- Database ---------------------------------------------------------------------------------

if [[ $DB_MOTORE == mysql ]]; then passo "Database (MySQL già presente)"; else passo "Database MariaDB"; fi

if [[ $DB_MOTORE == mariadb ]]; then
    # Dopo un MySQL tolto my.cnf può puntare ancora alla sua configurazione: MariaDB va con la propria.
    if [[ -f /etc/mysql/mariadb.cnf ]] && ! update-alternatives --query my.cnf 2>/dev/null | grep -q '^Value: /etc/mysql/mariadb.cnf$'; then
        update-alternatives --set my.cnf /etc/mysql/mariadb.cnf
    fi
    # Se l'utente mysql è stato tolto e ricreato (rimozione dei pacchetti), i dati rimasti appartengono al vecchio
    # numero utente e MariaDB non parte (Permission denied). Si ridanno all'utente mysql; non si cancella niente.
    # Si tocca il datadir solo se è una cartella propria sotto /var/lib (mai /, /var/lib o un mount altrui).
    dati_db=$(mariadbd --verbose --help 2>/dev/null | awk '$1 == "datadir" {print $2}')
    dati_db=${dati_db%/}
    [[ "$dati_db" =~ ^/var/lib/[A-Za-z0-9._-]+$ && ${dati_db##*/} != .* ]] || dati_db=""
    dati_mariadb=no
    [[ -n "$dati_db" ]] && { [[ -f "$dati_db/aria_log_control" ]] || [[ -f "$dati_db/mariadb_upgrade_info" ]]; } && dati_mariadb=si
    if [[ $dati_mariadb == si ]] \
        && [[ -n "$(find "$dati_db" -path "$dati_db/lost+found" -prune -o ! -user mysql -print -quit)" ]]; then
        info "i dati di MariaDB in $dati_db non appartengono all'utente mysql: li riassegno"
        find "$dati_db" -path "$dati_db/lost+found" -prune -o -exec chown -h mysql:mysql {} +
    fi
    # Dati senza tabelle di sistema (inizializzazione interrotta, per esempio da un primo tentativo fallito): MariaDB
    # non parte. Non contengono database usabili; si spostano accanto, senza cancellarli, e si riparte da capo.
    # Ma mariadbd crea aria_log_control anche partendo su dati di MySQL: con segni di MySQL o di database veri ci si ferma.
    if [[ $dati_mariadb == si && ! -f "$dati_db/mysql/db.frm" ]]; then
        motivo=""
        for segno in mysql.ibd undo_001 '#innodb_redo' auto.cnf mysql_upgrade_info mariadb_upgrade_info; do
            [[ -e "$dati_db/$segno" ]] && motivo="c'è $dati_db/$segno"
        done
        compgen -G "$dati_db/debian-*.flag" >/dev/null && motivo="c'è un file debian-*.flag di MySQL"
        [[ -n "$motivo" ]] || motivo=$(find "$dati_db" -mindepth 2 -maxdepth 2 \( -name '*.frm' -o -name '*.ibd' -o -name '*.MAD' \) \
            ! -path "$dati_db/mysql/*" ! -path "$dati_db/performance_schema/*" ! -path "$dati_db/sys/*" ! -path "$dati_db/test/*" \
            -printf "c'è un database: %p\n" -quit)
        if [[ -n "$motivo" ]]; then
            errore "MariaDB non trova le sue tabelle di sistema in $dati_db, ma lì ci sono dati da non toccare ($motivo): controlla a mano"
        fi
        parcheggio="${dati_db}.incompleti-$(date +%Y%m%d-%H%M%S)"
        servizio stop "$SERVIZIO_DB" || true
        mv "$dati_db" "$parcheggio"
        info "i dati di MariaDB in $dati_db erano incompleti (senza tabelle di sistema): spostati in $parcheggio"
    fi
    # Cartella mancante o vuota (anche da un'inizializzazione fallita): si crea il database di sistema.
    if [[ -n "$dati_db" ]] && [[ ! -e "$dati_db" || -z "$(ls -A "$dati_db" 2>/dev/null)" ]]; then
        install -d -o mysql -g mysql -m 750 "$dati_db"
        # Come utente mysql e non root: il profilo AppArmor di mariadbd non permette a root di cambiare utente
        # né di scrivere nella cartella di mysql ("Cannot change uid/gid", "Permission denied").
        (cd / && TMPDIR="" runuser -u mysql -- mariadb-install-db --datadir="$dati_db" --rpm --cross-bootstrap --disable-log-bin --skip-test-db >/dev/null) \
            || errore "non riesco a inizializzare MariaDB in $dati_db (vedi sopra)"
    fi
fi

if ! servizio start "$SERVIZIO_DB"; then
    systemd_attivo && journalctl -u "$SERVIZIO_DB" -n 20 --no-pager >&2
    errore "il database ($SERVIZIO_DB) non parte: il motivo è nelle righe qui sopra"
fi
for _ in $(seq 1 30); do "$DB_ADMIN" ping >/dev/null 2>&1 && break; sleep 1; done
if ! "$DB_ADMIN" ping >/dev/null 2>&1; then
    # apt blocca MySQL (FROZEN) quando i dati sono di una versione più recente di quella dei pacchetti.
    if [[ -f /etc/mysql/FROZEN ]]; then
        cat /etc/mysql/FROZEN >&2
        errore "MySQL è bloccato da apt (/etc/mysql/FROZEN, motivo qui sopra): i dati in /var/lib/mysql sono di un'altra versione"
    fi
    errore "il database ($SERVIZIO_DB) non risponde"
fi
"$DB_CLI" -e 'SELECT 1' >/dev/null 2>&1 \
    || errore "non riesco a entrare nel database come root: scrivi utente e password di un amministratore di $DB_MOTORE in /root/.my.cnf (sezione [client]) e rilancia"

[[ -f "$CARTELLA/.env" ]] || cp "$CARTELLA/.env.example" "$CARTELLA/.env"
chown root:"$UTENTE_WEB" "$CARTELLA/.env"
chmod 640 "$CARTELLA/.env"
ENV="$CARTELLA/.env"

DB_NOME=$(env_leggi "$ENV" DB_DATABASE); DB_NOME=${DB_NOME:-universe_calisthenics}
DB_UTENTE=$(env_leggi "$ENV" DB_USERNAME); DB_UTENTE=${DB_UTENTE:-universe}
# Con lettere maiuscole e minuscole, numeri e un simbolo: passa anche il controllo delle password di MySQL.
DB_PASSWORD=$(env_leggi "$ENV" DB_PASSWORD); DB_PASSWORD=${DB_PASSWORD:-$(casuale 32)-Uc7}
[[ "$DB_NOME" =~ ^[A-Za-z0-9_]+$ && "$DB_UTENTE" =~ ^[A-Za-z0-9_]+$ ]] || errore "DB_DATABASE e DB_USERNAME nel .env devono contenere solo lettere, numeri e _"
DB_PASSWORD_SQL=${DB_PASSWORD//\\/\\\\}; DB_PASSWORD_SQL=${DB_PASSWORD_SQL//\'/\\\'}

# Il sito usa un utente con i soli permessi sul suo database (root resta accessibile solo da root).
"$DB_CLI" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NOME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_UTENTE}'@'localhost' IDENTIFIED BY '${DB_PASSWORD_SQL}';
CREATE USER IF NOT EXISTS '${DB_UTENTE}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD_SQL}';
ALTER USER '${DB_UTENTE}'@'localhost' IDENTIFIED BY '${DB_PASSWORD_SQL}';
ALTER USER '${DB_UTENTE}'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD_SQL}';
GRANT ALL PRIVILEGES ON \`${DB_NOME}\`.* TO '${DB_UTENTE}'@'localhost';
GRANT ALL PRIVILEGES ON \`${DB_NOME}\`.* TO '${DB_UTENTE}'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL
info "database $DB_NOME, utente $DB_UTENTE"

# --- Configurazione (.env) --------------------------------------------------------------------

passo "Configurazione del sito (.env)"

env_scrivi "$ENV" APP_ENV "$AMBIENTE"
env_scrivi "$ENV" APP_DEBUG false
env_scrivi "$ENV" APP_URL "$URL_SITO"
if [[ $HTTP_LAN == si ]]; then env_scrivi "$ENV" ALLOW_HTTP_LAN true; else env_scrivi "$ENV" ALLOW_HTTP_LAN false; fi
env_scrivi "$ENV" SESSION_SECURE_COOKIE true
env_scrivi "$ENV" DB_CONNECTION mysql
env_scrivi "$ENV" DB_HOST 127.0.0.1
env_scrivi "$ENV" DB_PORT 3306
env_scrivi "$ENV" DB_DATABASE "$DB_NOME"
env_scrivi "$ENV" DB_USERNAME "$DB_UTENTE"
env_scrivi "$ENV" DB_PASSWORD "$DB_PASSWORD"
env_scrivi "$ENV" HASH_DRIVER "$HASH_DRIVER"

if [[ -n "$MAIL_HOST" ]]; then
    env_scrivi "$ENV" MAIL_MAILER smtp
    env_scrivi "$ENV" MAIL_HOST "$MAIL_HOST"
    env_scrivi "$ENV" MAIL_PORT "$MAIL_PORTA"
    env_scrivi "$ENV" MAIL_USERNAME "$MAIL_UTENTE"
    env_scrivi "$ENV" MAIL_PASSWORD "$MAIL_PASSWORD"
elif [[ -z "$(env_leggi "$ENV" MAIL_HOST)" ]]; then
    # Senza server di posta le email (link per la password, avvisi dei backup) finiscono nel log.
    env_scrivi "$ENV" MAIL_MAILER log
    avviso "nessun server di posta (--mail-host): le email vengono solo scritte in storage/logs"
fi
if [[ -n "$MAIL_MITTENTE" ]]; then
    env_scrivi "$ENV" MAIL_FROM_ADDRESS "$MAIL_MITTENTE"
elif [[ -z "$(env_leggi "$ENV" MAIL_FROM_ADDRESS)" ]]; then
    if [[ $DOMINIO_IP == no && $DOMINIO == *.* ]]; then
        env_scrivi "$ENV" MAIL_FROM_ADDRESS "noreply@${DOMINIO#www.}"
    else
        env_scrivi "$ENV" MAIL_FROM_ADDRESS noreply@universecalisthenics.ch
    fi
fi

# Backup cifrati in una cartella fuori dal sito (docs/backup.md).
mkdir -p "$CARTELLA_BACKUP"
# -R: le versioni precedenti facevano i backup con www-data, e ora l'utente del sito deve poterli gestire.
chown -R "$UTENTE_WEB:$UTENTE_WEB" "$CARTELLA_BACKUP"
chmod 700 "$CARTELLA_BACKUP"
[[ -n "$(env_leggi "$ENV" BACKUP_LOCAL_PATH)" ]] || env_scrivi "$ENV" BACKUP_LOCAL_PATH "$CARTELLA_BACKUP"
[[ -n "$(env_leggi "$ENV" BACKUP_ARCHIVE_PASSWORD)" ]] || env_scrivi "$ENV" BACKUP_ARCHIVE_PASSWORD "$(casuale 40)"
if [[ -z "$(env_leggi "$ENV" BACKUP_NOTIFICATION_EMAIL)" && -n "$ADMIN_EMAIL" ]]; then
    env_scrivi "$ENV" BACKUP_NOTIFICATION_EMAIL "$ADMIN_EMAIL"
fi

# --- Dipendenze PHP e JavaScript --------------------------------------------------------------

passo "Dipendenze PHP (composer install)"
# Senza gli script di Composer: l'unico che serve (package:discover) parte dopo, come utente del sito.
come_build "$PHP" "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
# Le cache della versione di prima (pacchetti, servizi, configurazione, rotte, eventi) potrebbero non
# andare bene con le dipendenze nuove, per esempio dopo un cambio di versione di Laravel: si tolgono
# tutte prima di lanciare artisan, e alla fine si rifanno.
find "$CARTELLA/bootstrap/cache" -maxdepth 1 -type f -name '*.php' -delete

passo "Dipendenze JavaScript e build (npm ci, npm run build)"
come_build npm ci --no-audit --no-fund
mkdir -p "$CASA_BUILD/env-vuoto" && chown "$UTENTE_BUILD:" "$CASA_BUILD/env-vuoto"
# Vite legge il .env, che l'utente della build non può leggere: gli si dà una cartella vuota.
come_build env UC_VITE_ENV_DIR="$CASA_BUILD/env-vuoto" npm run build

# --- Laravel ----------------------------------------------------------------------------------

passo "Preparazione del sito (chiave, tabelle, contenuti)"

artisan package:discover >/dev/null
artisan config:clear >/dev/null
if [[ -z "$(env_leggi "$ENV" APP_KEY)" ]]; then
    (cd "$CARTELLA" && "$PHP" artisan key:generate --force)
fi

if [[ $PRIMA_INSTALLAZIONE == no ]] && artisan migrate:status >/dev/null 2>&1; then
    info "backup prima dell'aggiornamento"
    artisan backup:run --only-db || avviso "backup non riuscito: continuo"
fi

artisan migrate --force
artisan db:seed --force

amministratori=$("$DB_CLI" -N -B "$DB_NOME" -e "SELECT COUNT(*) FROM users WHERE role = 'admin'" 2>/dev/null || echo 0)
if [[ "$amministratori" == 0 && -z "$ADMIN_EMAIL" && $INTERATTIVO == si ]]; then
    printf '\nNessun amministratore: creo il primo (Invio vuoto per saltare).\n'
    read -r -p "    Email: " ADMIN_EMAIL
    if [[ -n "$ADMIN_EMAIL" ]]; then
        read -r -p "    Nome: " ADMIN_NOME
        read -r -p "    Cognome: " ADMIN_COGNOME
    fi
fi

PASSWORD_ADMIN=""
if [[ -n "$ADMIN_EMAIL" ]]; then
    if uscita=$(artisan uc:crea-admin --nome="$ADMIN_NOME" --cognome="$ADMIN_COGNOME" --email="$ADMIN_EMAIL" 2>&1); then
        PASSWORD_ADMIN=$(printf '%s\n' "$uscita" | sed -n 's/^Password temporanea: //p')
        info "amministratore creato: $ADMIN_EMAIL (password temporanea alla fine e in $CREDENZIALI)"
        # Subito nel file dei segreti: se un passo successivo si ferma, la password non va persa.
        ( umask 077; echo "Amministratore creato il $(date '+%d.%m.%Y %H:%M'): $ADMIN_EMAIL, password temporanea $PASSWORD_ADMIN (vale 7 giorni)" >>"$CREDENZIALI" )
    elif [[ "$uscita" == *"già usata"* ]]; then
        info "l'amministratore $ADMIN_EMAIL esiste già"
    else
        printf '%s\n' "$uscita"
        errore "non sono riuscito a creare l'amministratore"
    fi
    [[ -n "$(env_leggi "$ENV" BACKUP_NOTIFICATION_EMAIL)" ]] || env_scrivi "$ENV" BACKUP_NOTIFICATION_EMAIL "$ADMIN_EMAIL"
elif [[ "$amministratori" == 0 ]]; then
    avviso "nessun amministratore: crealo con  sudo universe-artisan uc:crea-admin"
fi

artisan config:cache
artisan route:cache
artisan view:cache

# --- Certificato HTTPS ------------------------------------------------------------------------

CARTELLA_CERTIFICATO=/etc/ssl/universe-calisthenics
CERTIFICATO="$CARTELLA_CERTIFICATO/certificato.pem"
CHIAVE_CERTIFICATO="$CARTELLA_CERTIFICATO/chiave.pem"

if [[ $HTTP_LAN == no ]]; then
    passo "Certificato HTTPS"
    mkdir -p "$CARTELLA_CERTIFICATO"
    chmod 700 "$CARTELLA_CERTIFICATO"
    if [[ -f /etc/letsencrypt/live/$DOMINIO/fullchain.pem ]]; then
        CERTIFICATO=/etc/letsencrypt/live/$DOMINIO/fullchain.pem
        CHIAVE_CERTIFICATO=/etc/letsencrypt/live/$DOMINIO/privkey.pem
        info "Let's Encrypt, già presente"
    elif [[ ! -f "$CERTIFICATO" ]] || ! openssl x509 -in "$CERTIFICATO" -noout -checkend 2592000 >/dev/null 2>&1 \
        || ! openssl x509 -in "$CERTIFICATO" -noout -text | grep -F "$DOMINIO" >/dev/null; then
        # Autofirmato (vale 2 anni): il browser chiede di confermare. Con --letsencrypt viene sostituito.
        if [[ $DOMINIO_IP == si ]]; then nomi="IP:$DOMINIO,DNS:localhost"; else nomi="DNS:$DOMINIO,DNS:localhost"; fi
        openssl req -x509 -newkey rsa:3072 -sha256 -nodes -days 730 -subj "/CN=$DOMINIO/O=Universe Calisthenics" \
            -addext "subjectAltName=$nomi" -addext "basicConstraints=critical,CA:FALSE" \
            -addext "keyUsage=critical,digitalSignature,keyEncipherment" -addext "extendedKeyUsage=serverAuth" \
            -keyout "$CHIAVE_CERTIFICATO" -out "$CERTIFICATO" 2>/dev/null
        chmod 600 "$CHIAVE_CERTIFICATO"
        info "certificato autofirmato per $DOMINIO"
    else
        info "certificato autofirmato già presente"
    fi
fi

# --- Server web -------------------------------------------------------------------------------

passo "Server web ($SERVER_WEB)"

PUBBLICA="$CARTELLA/public"

# Su un server condiviso il sito risponde solo al suo nome: "localhost" resta agli altri siti.
NOMI_SITO=$DOMINIO
[[ $WEB_CONDIVISO == si ]] || NOMI_SITO="$DOMINIO localhost"

scrivi_nginx() {
    local conf intestazioni
    if [[ $FAMIGLIA == debian ]]; then
        conf=/etc/nginx/sites-available/universe-calisthenics.conf
        # Il sito d'esempio occuperebbe la porta 80; se nginx serve già altri siti resta tutto com'è.
        [[ $WEB_CONDIVISO == si ]] || rm -f /etc/nginx/sites-enabled/default
        ln -sfn "$conf" /etc/nginx/sites-enabled/universe-calisthenics.conf
        SITO_ATTIVO=/etc/nginx/sites-enabled/universe-calisthenics.conf
    else
        conf=/etc/nginx/conf.d/universe-calisthenics.conf
        SITO_ATTIVO=$conf
    fi
    intestazioni=/etc/nginx/universe-calisthenics-header.conf

    {
        echo '# Scritto da scripts/linux/installa.sh: le modifiche a mano si perdono a ogni installazione.'
        echo 'add_header X-Content-Type-Options "nosniff" always;'
        echo 'add_header X-Frame-Options "DENY" always;'
        echo 'add_header Referrer-Policy "strict-origin-when-cross-origin" always;'
        if [[ $HTTP_LAN == no && $AMBIENTE == production ]]; then
            echo 'add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;'
        fi
    } >"$intestazioni"

    # Su un server senza IPv6 nginx non parte se ascolta anche su [::] (anche nel sito d'esempio di Fedora e RHEL).
    local IPV6=no
    [[ -s /proc/net/if_inet6 ]] && IPV6=si
    if [[ $IPV6 == no ]] && grep -E '^\s*listen\s*\[::\]:80' /etc/nginx/nginx.conf >/dev/null; then
        info "server senza IPv6: commento listen [::]:80 in /etc/nginx/nginx.conf"
        sed -i 's/^\(\s*listen\s*\[::\]:80.*\)$/#\1/' /etc/nginx/nginx.conf
    fi

    local sito
    sito=$(cat <<NGINX
    root ${PUBBLICA};
    index index.php;
    charset utf-8;
    client_max_body_size 64m;
    server_tokens off;

    location ~ /\.(?!well-known) { deny all; }

    # Solo le foto WebP generate dal sito, mai script.
    location ^~ /media/ {
        location ~ ^/media/[a-z0-9]+/[0-9]+\.webp\$ {
            include ${intestazioni};
            add_header Content-Security-Policy "default-src 'none'; sandbox" always;
            expires 30d;
        }
        return 404;
    }

    location ^~ /build/assets/ {
        include ${intestazioni};
        add_header Cache-Control "public, max-age=31536000, immutable" always;
        try_files \$uri =404;
    }

    # Le pagine ricevono gli header dall'app; i file statici serviti da qui li ricevono dal file comune.
    location / {
        include ${intestazioni};
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    # Si esegue solo index.php.
    location = /index.php {
        fastcgi_pass unix:${SOCKET_PHP};
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_hide_header X-Powered-By;
    }

    location ~ \.php\$ { return 404; }
NGINX
)

    {
        echo '# Scritto da scripts/linux/installa.sh: le modifiche a mano si perdono a ogni installazione.'
        if [[ $HTTP_LAN == si ]]; then
            echo '# Modalità HTTP per prove in rete locale (--http-lan): nessuna cifratura.'
            echo 'server {'
            echo "    listen ${PORTA_HTTP};"
            [[ $IPV6 == si ]] && echo "    listen [::]:${PORTA_HTTP};"
            echo "    server_name ${NOMI_SITO};"
            echo "$sito"
            echo '}'
        else
            echo 'server {'
            echo "    listen ${PORTA_HTTP};"
            [[ $IPV6 == si ]] && echo "    listen [::]:${PORTA_HTTP};"
            echo "    server_name ${NOMI_SITO};"
            echo '    server_tokens off;'
            echo "    location ^~ /.well-known/acme-challenge/ { root ${PUBBLICA}; default_type text/plain; }"
            echo "    location / { return 301 https://${DOMINIO}${SUFFISSO_HTTPS}\$request_uri; }"
            echo '}'
            echo ''
            echo 'server {'
            echo "    listen ${PORTA_HTTPS} ssl;"
            [[ $IPV6 == si ]] && echo "    listen [::]:${PORTA_HTTPS} ssl;"
            echo '    http2 on;'
            echo "    server_name ${NOMI_SITO};"
            echo "    ssl_certificate ${CERTIFICATO};"
            echo "    ssl_certificate_key ${CHIAVE_CERTIFICATO};"
            echo '    ssl_protocols TLSv1.2 TLSv1.3;'
            echo '    ssl_session_cache shared:universe:10m;'
            echo "$sito"
            echo '}'
        fi
    } >"$conf"

    # "http2 on" esiste da nginx 1.25.1; prima si scrive nella riga listen.
    local prova
    prova=$(nginx -t 2>&1 || true)
    if [[ $prova == *'unknown directive "http2"'* ]]; then
        sed -i -e '/^    http2 on;$/d' -e 's/^\(    listen [^;]* ssl\);/\1 http2;/' "$conf"
    fi
    nginx -t || ritira_sito "nginx rifiuta la configurazione del sito (vedi qui sopra)"
}

ritira_sito() {
    # La configurazione del sito non va: la si toglie subito, così al prossimo avvio il server web
    # parte ancora e gli altri siti continuano a funzionare.
    rm -f "$SITO_ATTIVO"
    errore "$1: ho tolto la configurazione del sito, gli altri siti di $SERVER_WEB non cambiano"
}

scrivi_apache() {
    local conf log
    if [[ $FAMIGLIA == debian ]]; then
        conf=/etc/apache2/sites-available/universe-calisthenics.conf
        SITO_ATTIVO=/etc/apache2/sites-enabled/universe-calisthenics.conf
        log='${APACHE_LOG_DIR}'
        # Moduli che si aggiungono senza cambiare gli altri siti; PHP passa da PHP-FPM solo per questo sito.
        a2enmod -q proxy_fcgi setenvif rewrite headers >/dev/null
        [[ $HTTP_LAN == si ]] || a2enmod -q ssl >/dev/null
        if [[ $WEB_CONDIVISO == no ]]; then
            # Apache solo per questo sito: mpm_event e HTTP/2 al posto di mod_php.
            a2dismod -q "php${PHP_VERSIONE}" mpm_prefork >/dev/null 2>&1 || true
            a2enmod -q mpm_event http2 >/dev/null
            a2dissite -q 000-default >/dev/null 2>&1 || true
        fi
    else
        conf=/etc/httpd/conf.d/universe-calisthenics.conf
        SITO_ATTIVO=$conf
        log=logs
        if [[ $WEB_CONDIVISO == no ]]; then
            # La pagina di benvenuto e l'host HTTPS d'esempio di mod_ssl coprirebbero il sito.
            [[ -f /etc/httpd/conf.d/welcome.conf ]] && : >/etc/httpd/conf.d/welcome.conf
            if [[ -f /etc/httpd/conf.d/ssl.conf ]]; then
                sed -i '/^<VirtualHost _default_:443>/,/^<\/VirtualHost>/d' /etc/httpd/conf.d/ssl.conf
            fi
        fi
    fi

    # Le porte non standard vanno aperte in Apache, se nessun'altra configurazione lo fa già.
    local ascolto=() porta
    for porta in "$PORTA_HTTP" "$PORTA_HTTPS"; do
        [[ $porta == "$PORTA_HTTPS" && $HTTP_LAN == si ]] && continue
        [[ $porta == 80 || $porta == 443 ]] && continue
        if ! grep -rhE "^\s*Listen\s+(\S+:)?${porta}(\s|$)" /etc/apache2 /etc/httpd --include='*.conf' 2>/dev/null \
            | grep -v universe-calisthenics >/dev/null; then
            ascolto+=("Listen ${porta}")
        fi
    done

    local cartella_pubblica
    cartella_pubblica=$(cat <<APACHE
    ServerName ${DOMINIO}
$([[ $WEB_CONDIVISO == si ]] || echo '    ServerAlias localhost')
    DocumentRoot ${PUBBLICA}
    <FilesMatch "\.php\$">
        SetHandler "proxy:unix:${SOCKET_PHP}|fcgi://localhost"
    </FilesMatch>
    <Directory ${PUBBLICA}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    <Directory ${CARTELLA}>
        Options -Indexes
    </Directory>
    LimitRequestBody 67108864
    ErrorLog ${log}/universe-calisthenics-errori.log
    CustomLog ${log}/universe-calisthenics-accessi.log combined
APACHE
)

    {
        echo '# Scritto da scripts/linux/installa.sh: le modifiche a mano si perdono a ogni installazione.'
        echo 'ServerTokens Prod'
        echo 'ServerSignature Off'
        [[ ${#ascolto[@]} -eq 0 ]] || printf '%s\n' "${ascolto[@]}"
        echo "<VirtualHost *:${PORTA_HTTP}>"
        echo "$cartella_pubblica"
        if [[ $HTTP_LAN == si ]]; then
            echo '    # Modalità HTTP per prove in rete locale (--http-lan): public/.htaccess non sposta su HTTPS.'
            echo '    SetEnvIf Request_URI "." ALLOW_HTTP_LAN=1'
        else
            echo '    # Tutto su HTTPS (anche con una porta diversa dalla 443), tranne la verifica di Let'"'"'s Encrypt.'
            echo '    RewriteEngine On'
            echo '    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/'
            echo "    RewriteRule ^ https://${DOMINIO}${SUFFISSO_HTTPS}%{REQUEST_URI} [R=301,L]"
        fi
        echo '</VirtualHost>'
        if [[ $HTTP_LAN == no ]]; then
            echo ''
            echo "<VirtualHost *:${PORTA_HTTPS}>"
            echo "$cartella_pubblica"
            echo '    SSLEngine on'
            echo "    SSLCertificateFile ${CERTIFICATO}"
            echo "    SSLCertificateKeyFile ${CHIAVE_CERTIFICATO}"
            echo '    SSLProtocol -all +TLSv1.2 +TLSv1.3'
            [[ $WEB_CONDIVISO == si ]] || echo '    Protocols h2 http/1.1'
            echo '</VirtualHost>'
        fi
    } >"$conf"

    [[ $FAMIGLIA == debian ]] && a2ensite -q universe-calisthenics >/dev/null
    apachectl configtest || ritira_sito "Apache rifiuta la configurazione del sito (vedi qui sopra)"
}

ricarica_o_avvia() {
    # Su un servizio condiviso e già acceso basta ricaricare: le richieste in corso degli altri siti non si interrompono.
    if systemd_attivo && systemctl is-active --quiet "$1"; then servizio reload "$1"; else servizio restart "$1"; fi
}

# Passando da nginx ad Apache (o il contrario) l'altro server lascerebbe occupate le porte 80 e 443.
if [[ $SERVER_WEB == nginx ]]; then
    ALTRO_SERVIZIO=apache2; [[ $FAMIGLIA == debian ]] || ALTRO_SERVIZIO=httpd
    ALTRE_CONFIGURAZIONI=(/etc/apache2/sites-enabled/universe-calisthenics.conf /etc/apache2/sites-available/universe-calisthenics.conf /etc/httpd/conf.d/universe-calisthenics.conf)
else
    ALTRO_SERVIZIO=nginx
    ALTRE_CONFIGURAZIONI=(/etc/nginx/sites-enabled/universe-calisthenics.conf /etc/nginx/sites-available/universe-calisthenics.conf /etc/nginx/conf.d/universe-calisthenics.conf)
fi
if [[ $SERVER_WEB == nginx ]]; then ALTRO_SERVER=apache; else ALTRO_SERVER=nginx; fi
for file in "${ALTRE_CONFIGURAZIONI[@]}"; do
    if [[ -e $file || -L $file ]]; then
        rm -f "$file"
        info "tolta la configurazione precedente per $ALTRO_SERVIZIO: $file"
        # Si spegne solo se serviva soltanto a questo sito.
        if [[ "$(altri_siti "$ALTRO_SERVER")" -eq 0 ]]; then
            servizio stop "$ALTRO_SERVIZIO" 2>/dev/null || true
            servizio disable "$ALTRO_SERVIZIO" 2>/dev/null || true
        else
            servizio reload "$ALTRO_SERVIZIO" 2>/dev/null || true
        fi
    fi
done

if [[ $SERVER_WEB == nginx ]]; then scrivi_nginx; else scrivi_apache; fi

# SELinux (Fedora, RHEL): il server web può scrivere solo nelle cartelle del sito che servono.
if command -v selinuxenabled >/dev/null && selinuxenabled; then
    info "SELinux: permessi per le cartelle scrivibili e per database e posta"
    for percorso in "$CARTELLA/storage" "$CARTELLA/bootstrap/cache" "$CARTELLA/public/media"; do
        semanage fcontext -a -t httpd_sys_rw_content_t "${percorso}(/.*)?" 2>/dev/null \
            || semanage fcontext -m -t httpd_sys_rw_content_t "${percorso}(/.*)?"
    done
    semanage fcontext -a -t httpd_sys_content_t "${CARTELLA}(/.*)?" 2>/dev/null || true
    restorecon -RF "$CARTELLA" "$CARTELLA_CERTIFICATO" 2>/dev/null || restorecon -RF "$CARTELLA"
    setsebool -P httpd_can_network_connect_db 1
    setsebool -P httpd_can_network_connect 1
    for porta in "$PORTA_HTTP" "$PORTA_HTTPS"; do
        [[ $porta == 80 || $porta == 443 ]] && continue
        semanage port -a -t http_port_t -p tcp "$porta" 2>/dev/null \
            || semanage port -m -t http_port_t -p tcp "$porta" 2>/dev/null || true
    done
fi

if [[ $PHP_CONDIVISO == si ]]; then ricarica_o_avvia "$SERVIZIO_PHP"; else servizio restart "$SERVIZIO_PHP"; fi
if [[ $WEB_CONDIVISO == si ]]; then azione_web=ricarica_o_avvia; else azione_web="servizio restart"; fi
if ! $azione_web "$SERVIZIO_WEB"; then
    # Si toglie il sito e si riaccende il server web com'era, per gli altri siti.
    rm -f "$SITO_ATTIVO"
    $azione_web "$SERVIZIO_WEB" || true
    errore "$SERVIZIO_WEB non è ripartito con il sito: ho tolto la sua configurazione. Dettagli: journalctl -u $SERVIZIO_WEB"
fi

if [[ -n "$LETSENCRYPT_EMAIL" && ! -f /etc/letsencrypt/live/$DOMINIO/fullchain.pem ]]; then
    passo "Certificato Let's Encrypt per $DOMINIO"
    certbot certonly --webroot -w "$PUBBLICA" -d "$DOMINIO" --email "$LETSENCRYPT_EMAIL" \
        --agree-tos --non-interactive --keep-until-expiring \
        --deploy-hook "systemctl reload $SERVIZIO_WEB"
    CERTIFICATO=/etc/letsencrypt/live/$DOMINIO/fullchain.pem
    CHIAVE_CERTIFICATO=/etc/letsencrypt/live/$DOMINIO/privkey.pem
    if [[ $SERVER_WEB == nginx ]]; then scrivi_nginx; else scrivi_apache; fi
    ricarica_o_avvia "$SERVIZIO_WEB"
    info "certificato installato; si rinnova da solo (timer di certbot)"
fi

# --- Operazioni pianificate -------------------------------------------------------------------

passo "Operazioni pianificate (cron ogni minuto)"

cat >/etc/cron.d/universe-calisthenics <<CRON
# Scritto da scripts/linux/installa.sh: backup, pulizie ed email in coda (docs/installazione.md).
SHELL=/bin/sh
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * ${UTENTE_WEB} cd ${CARTELLA} && ${PHP} artisan schedule:run >> /dev/null 2>&1
CRON
chmod 644 /etc/cron.d/universe-calisthenics
servizio start "$SERVIZIO_CRON"

# --- Firewall ---------------------------------------------------------------------------------

if [[ $FIREWALL == si ]]; then
    if command -v ufw >/dev/null && ufw status 2>/dev/null | grep 'Status: active' >/dev/null; then
        passo "Firewall (ufw)"
        ufw allow "$PORTA_HTTP/tcp" >/dev/null
        [[ $HTTP_LAN == no ]] && ufw allow "$PORTA_HTTPS/tcp" >/dev/null
        info "porte aperte: $PORTA_HTTP$([[ $HTTP_LAN == no ]] && echo " e $PORTA_HTTPS")"
    elif command -v firewall-cmd >/dev/null && firewall-cmd --state >/dev/null 2>&1; then
        passo "Firewall (firewalld)"
        firewall-cmd --permanent --add-port="$PORTA_HTTP/tcp" >/dev/null
        [[ $HTTP_LAN == no ]] && firewall-cmd --permanent --add-port="$PORTA_HTTPS/tcp" >/dev/null
        firewall-cmd --reload >/dev/null
        info "porte aperte: $PORTA_HTTP$([[ $HTTP_LAN == no ]] && echo " e $PORTA_HTTPS")"
    fi
fi

# --- Avvio automatico -------------------------------------------------------------------------

# Comando per artisan da qualsiasi cartella, con l'utente e la versione di PHP giusti.
cat >/usr/local/bin/universe-artisan <<COMANDO
#!/bin/sh
# Scritto da scripts/linux/installa.sh. Uso: sudo universe-artisan uc:sblocca-admin EMAIL
cd '${CARTELLA}' && exec runuser -u '${UTENTE_WEB}' -- '${PHP}' artisan "\$@"
COMANDO
chmod 755 /usr/local/bin/universe-artisan

# Dopo una reinstallazione il sito è acceso: un vecchio "servizi.sh ferma" non vale più.
rm -f /etc/universe-calisthenics.sito-spento /etc/universe-calisthenics.cron-spento

cat >"$CONFIGURAZIONE" <<CONF
# Scritto da scripts/linux/installa.sh, letto da scripts/linux/servizi.sh.
CARTELLA=${CARTELLA}
UTENTE_WEB=${UTENTE_WEB}
PHP_CONDIVISO=${PHP_CONDIVISO}
SERVIZIO_WEB=${SERVIZIO_WEB}
SERVIZIO_PHP=${SERVIZIO_PHP}
SERVIZIO_DB=${SERVIZIO_DB}
SERVIZIO_CRON=${SERVIZIO_CRON}
SERVER_WEB_SCELTO=${SERVER_WEB}
# "si": il servizio serve anche ad altro su questo server, servizi.sh non lo ferma.
WEB_CONDIVISO=${WEB_CONDIVISO}
DB_CONDIVISO=${DB_CONDIVISO}
SITO_ATTIVO=${SITO_ATTIVO}
# Per scripts/linux/aggiorna.sh: le opzioni con cui rilanciare l'installazione e dove provare il sito.
OPZIONI_INSTALLAZIONE=$(printf '%q' "${OPZIONI_SALVATE[*]@Q}")
DOMINIO=$(printf '%q' "$DOMINIO")
PORTA_HTTP=${PORTA_HTTP}
PORTA_HTTPS=${PORTA_HTTPS}
HTTP_LAN=${HTTP_LAN}
CONF
chmod 644 "$CONFIGURAZIONE"

passo "Avvio automatico all'accensione"
if [[ $AVVIO_AUTOMATICO == si ]]; then
    "$CARTELLA/scripts/linux/servizi.sh" avvio-automatico attiva
else
    "$CARTELLA/scripts/linux/servizi.sh" avvio-automatico disattiva
fi

# --- Controllo finale -------------------------------------------------------------------------

passo "Controllo della configurazione (php artisan uc:controlla)"
artisan uc:controlla || avviso "ci sono voci DA CORREGGERE: leggile qui sopra"

passo "Prova del sito"
for _ in $(seq 1 10); do
    if [[ $HTTP_LAN == si ]]; then
        codice=$(curl --noproxy '*' -s -o /dev/null -w '%{http_code}' -H "Host: $DOMINIO" "http://127.0.0.1:$PORTA_HTTP/" || true)
    else
        codice=$(curl --noproxy '*' -sk -o /dev/null -w '%{http_code}' --resolve "$DOMINIO:$PORTA_HTTPS:127.0.0.1" "https://$DOMINIO:$PORTA_HTTPS/" || true)
    fi
    [[ "$codice" == 200 ]] && break
    [[ "$codice" == 503 && -f "$CARTELLA/storage/framework/down" ]] && break
    sleep 1
done
if [[ "$codice" == 200 ]]; then info "la pagina iniziale risponde (200)"
elif [[ "$codice" == 503 && -f "$CARTELLA/storage/framework/down" ]]; then info "il sito è in manutenzione (aggiornamento in corso)"
else avviso "la pagina iniziale risponde con il codice $codice"; fi

# --- Riepilogo --------------------------------------------------------------------------------

{
    echo "Universe Calisthenics: dati dell'installazione del $(date '+%d.%m.%Y %H:%M')"
    echo "Copiali nel gestore di password della palestra, poi cancella questo file."
    echo
    echo "Sito: $URL_SITO"
    echo "Cartella: $CARTELLA"
    echo "Database: $DB_NOME, utente $DB_UTENTE, password $DB_PASSWORD"
    echo "APP_KEY: $(env_leggi "$ENV" APP_KEY)"
    echo "BACKUP_ARCHIVE_PASSWORD: $(env_leggi "$ENV" BACKUP_ARCHIVE_PASSWORD)"
} >"$CREDENZIALI.nuovo"
if [[ -f "$CREDENZIALI" ]]; then
    { echo; cat "$CREDENZIALI"; } >>"$CREDENZIALI.nuovo"
fi
mv "$CREDENZIALI.nuovo" "$CREDENZIALI"
chmod 600 "$CREDENZIALI"

printf '\n%s%sInstallazione completata.%s\n\n' "$VERDE" "$GRASSETTO" "$NORMALE"
echo "  Sito:           $URL_SITO"
echo "  Accesso:        $URL_SITO/accedi"
if [[ -n "$PASSWORD_ADMIN" ]]; then
    echo "  Amministratore: $ADMIN_EMAIL"
    # Solo sullo schermo: il registro dell'installazione non deve contenere la password.
    if { : >/dev/tty; } 2>/dev/null; then
        echo "  Password temporanea (vale 7 giorni, al primo accesso si cambia e si attiva la 2FA): $PASSWORD_ADMIN" >/dev/tty
    else
        echo "  Password temporanea: nel file $CREDENZIALI"
    fi
fi
echo "  Segreti:        $CREDENZIALI (solo root): copiali altrove e cancella il file"
echo "  Registro:       $LOG"
echo "  Servizi:        sudo $CARTELLA/scripts/linux/servizi.sh stato"
echo "  Comandi:        sudo universe-artisan ...   (per esempio uc:sblocca-admin EMAIL, uc:crea-admin, uc:controlla)"
if [[ $HTTP_LAN == no && -z "$LETSENCRYPT_EMAIL" ]]; then
    echo
    echo "  Il certificato è autofirmato: il browser chiede di confermare l'eccezione."
    echo "  Con un dominio pubblico rilancia con --dominio NOME --letsencrypt EMAIL."
fi
if [[ $HTTP_LAN == si ]]; then
    echo
    echo "  ${GIALLO}Modalità HTTP per la rete locale: non usarla su un server raggiungibile da Internet.${NORMALE}"
    echo "  Per passare a HTTPS rilancia lo script senza --http-lan."
fi
