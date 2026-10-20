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

errore() { printf 'ERRORE: %s\n' "$*" >&2; exit 1; }

uso() {
    sed -n '2,8p' "$0" | sed 's/^# \{0,1\}//'
    exit "${1:-0}"
}

[[ $# -ge 1 ]] || uso 1
[[ $1 == --help || $1 == -h ]] && uso 0
[[ $EUID -eq 0 ]] || errore "lancia lo script come root: sudo $0 $*"
[[ -r $CONFIGURAZIONE ]] || errore "manca $CONFIGURAZIONE: prima installa il sito con scripts/linux/installa.sh"

# shellcheck disable=SC1090
. "$CONFIGURAZIONE"
SERVIZI=("$SERVIZIO_DB" "$SERVIZIO_PHP" "$SERVIZIO_WEB" "$SERVIZIO_CRON")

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
        ;;

    avvia|riavvia)
        richiede_systemd
        [[ -f $CRON || ! -f $CRON_SPENTO ]] || mv "$CRON_SPENTO" "$CRON"
        if [[ $1 == avvia ]]; then systemctl start "${SERVIZI[@]}"; else systemctl restart "${SERVIZI[@]}"; fi
        echo "Servizi avviati. Sito in $CARTELLA."
        ;;

    ferma)
        richiede_systemd
        # Il cron resta acceso per il resto del sistema: si sospendono solo le operazioni del sito.
        [[ ! -f $CRON ]] || mv "$CRON" "$CRON_SPENTO"
        systemctl stop "$SERVIZIO_WEB" "$SERVIZIO_PHP" "$SERVIZIO_DB"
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
                    # Il cron serve anche al resto del sistema e resta attivo.
                    systemctl disable --quiet "$SERVIZIO_WEB" "$SERVIZIO_PHP" "$SERVIZIO_DB"
                    echo "Avvio automatico spento: dopo un riavvio del server lancia  sudo $0 avvia"
                    echo "Nota: $SERVIZIO_WEB, $SERVIZIO_PHP e $SERVIZIO_DB non partono più da soli anche per eventuali altri siti di questo server."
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
