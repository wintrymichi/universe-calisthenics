#!/usr/bin/env bash
# Avvia, ferma e controlla i servizi del sito installato con scripts/linux/installa.sh,
# e decide se ripartono da soli all'accensione del server.
#
#   sudo scripts/linux/servizi.sh stato
#   sudo scripts/linux/servizi.sh avvia | ferma | riavvia
#   sudo scripts/linux/servizi.sh avvio-automatico attiva | disattiva | stato

set -Eeuo pipefail

CONFIGURAZIONE=/etc/universe-calisthenics.conf
CRON=/etc/cron.d/universe-calisthenics
CRON_SPENTO=/etc/universe-calisthenics.cron-spento
SITO_SPENTO=/etc/universe-calisthenics.sito-spento

errore() { printf 'ERRORE: %s\n' "$*" >&2; exit 1; }

uso() {
    sed -n '2,8p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-0}"
}

[[ $# -ge 1 ]] || uso 1
[[ $1 == --help || $1 == -h ]] && uso 0
[[ $EUID -eq 0 ]] || errore "lancia lo script come root: sudo $0 $*"
[[ -r $CONFIGURAZIONE ]] || errore "manca $CONFIGURAZIONE: prima installa il sito con scripts/linux/installa.sh"

WEB_CONDIVISO=no
DB_CONDIVISO=no
PHP_CONDIVISO=no
SITO_ATTIVO=""
# shellcheck disable=SC1090
. "$CONFIGURAZIONE"
SERVIZI=("$SERVIZIO_DB" "$SERVIZIO_PHP" "$SERVIZIO_WEB" "$SERVIZIO_CRON")

# I servizi che servono anche ad altro su questo server (altri siti, altri database) non si fermano mai:
# per il server web si spegne solo la configurazione di questo sito.
PROPRI=()
[[ $DB_CONDIVISO == si ]] || PROPRI+=("$SERVIZIO_DB")
[[ $PHP_CONDIVISO == si || $WEB_CONDIVISO == si ]] || PROPRI+=("$SERVIZIO_PHP")
[[ $WEB_CONDIVISO == si ]] || PROPRI+=("$SERVIZIO_WEB")

sito_spegni() {
    [[ $WEB_CONDIVISO == si && -n $SITO_ATTIVO && ( -e $SITO_ATTIVO || -L $SITO_ATTIVO ) ]] || return 0
    mv "$SITO_ATTIVO" "$SITO_SPENTO"
    systemctl reload "$SERVIZIO_WEB"
}

sito_accendi() {
    [[ -e $SITO_SPENTO || -L $SITO_SPENTO ]] || return 0
    if [[ -e $SITO_ATTIVO || -L $SITO_ATTIVO ]]; then rm -f "$SITO_SPENTO"; else mv "$SITO_SPENTO" "$SITO_ATTIVO"; fi
}

systemd_attivo() { [[ -d /run/systemd/system ]]; }

richiede_systemd() {
    systemd_attivo || errore "questo sistema non usa systemd (per esempio un container): avvia i servizi a mano"
}

case "$1" in
    stato)
        richiede_systemd
        for nome in "${SERVIZI[@]}"; do
            printf '  %-14s %-10s avvio automatico: %s\n' "$nome" \
                "$(systemctl is-active "$nome" 2>/dev/null || true)" \
                "$(systemctl is-enabled "$nome" 2>/dev/null || true)"
        done
        if [[ -f $CRON ]]; then echo "  operazioni pianificate (cron del sito): attive"; else echo "  operazioni pianificate (cron del sito): spente"; fi
        if [[ $WEB_CONDIVISO == si ]]; then
            if [[ -e $SITO_SPENTO || -L $SITO_SPENTO ]]; then echo "  sito in $SERVIZIO_WEB: spento"; else echo "  sito in $SERVIZIO_WEB: acceso"; fi
        fi
        ;;

    avvia|riavvia)
        richiede_systemd
        [[ -f $CRON || ! -f $CRON_SPENTO ]] || mv "$CRON_SPENTO" "$CRON"
        sito_accendi
        if [[ $1 == avvia ]]; then
            systemctl start "${SERVIZI[@]}"
        else
            [[ ${#PROPRI[@]} -eq 0 ]] || systemctl restart "${PROPRI[@]}"
        fi
        # Quelli condivisi si ricaricano soltanto, senza interrompere gli altri siti.
        [[ $WEB_CONDIVISO == no ]] || systemctl reload "$SERVIZIO_WEB"
        [[ $PHP_CONDIVISO == no && $WEB_CONDIVISO == no ]] || systemctl reload "$SERVIZIO_PHP"
        echo "Servizi avviati. Sito in $CARTELLA."
        ;;

    ferma)
        richiede_systemd
        # Il cron resta acceso per il resto del sistema: si sospendono solo le operazioni del sito.
        [[ ! -f $CRON ]] || mv "$CRON" "$CRON_SPENTO"
        sito_spegni
        [[ ${#PROPRI[@]} -eq 0 ]] || systemctl stop "${PROPRI[@]}"
        echo "Sito fermo. Per riavviarlo: sudo $0 avvia"
        ;;

    avvio-automatico)
        [[ $# -ge 2 ]] || uso 1
        case "$2" in
            attiva)
                if systemd_attivo; then
                    systemctl enable --quiet "${SERVIZI[@]}"
                    echo "Avvio automatico attivo: all'accensione il sito riparte da solo."
                else
                    echo "Questo sistema non usa systemd: l'avvio automatico non si può impostare da qui."
                fi
                ;;
            disattiva)
                if systemd_attivo; then
                    # Il cron serve anche al resto del sistema e resta attivo, come i servizi condivisi.
                    [[ ${#PROPRI[@]} -eq 0 ]] || systemctl disable --quiet "${PROPRI[@]}"
                    if [[ $WEB_CONDIVISO == si || $DB_CONDIVISO == si || $PHP_CONDIVISO == si ]]; then
                        echo "Avvio automatico spento per ${PROPRI[*]:-nessun servizio}."
                        echo "Il server web o il database servono anche ad altro e ripartono comunque: per tenere spento il sito usa  sudo $0 ferma"
                    else
                        echo "Avvio automatico spento: dopo un riavvio del server lancia  sudo $0 avvia"
                    fi
                else
                    echo "Questo sistema non usa systemd: nulla da cambiare."
                fi
                ;;
            stato)
                richiede_systemd
                for nome in "$SERVIZIO_WEB" "$SERVIZIO_PHP" "$SERVIZIO_DB"; do
                    printf '  %-14s %s\n' "$nome" "$(systemctl is-enabled "$nome" 2>/dev/null || true)"
                done
                ;;
            *) uso 1 ;;
        esac
        ;;

    *) uso 1 ;;
esac
