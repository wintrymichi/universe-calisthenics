#!/usr/bin/env python3
"""Rigenera in resources/css/motion.css le regole delle foto dell'apertura che si alternano.

Il sito pubblico non usa JavaScript, quindi per ogni numero di foto (da 2 a MAX_FOTO) serve
un'animazione CSS con le sue percentuali. Uso: python3 scripts/sviluppo/foto-che-si-alternano.py
Tiene il blocco tra i commenti «Foto dell'apertura che si alternano» e «Galleria».
Se cambi MAX_FOTO, cambia anche il massimo in app/Content/Blueprints.php (MAX_FOTO − 1 foto in più).
"""
from pathlib import Path

MAX_FOTO = 48  # la prima + 47 foto in più
T = 6.0  # secondi in cui ogni foto resta piena
F = 1.2  # secondi di dissolvenza
P = T - F  # la foto si mostra (e si scarica) così tanti secondi prima di comparire

CSS = Path(__file__).resolve().parents[2] / 'resources/css/motion.css'
START = "    /* ---------- Foto dell'apertura che si alternano ----------"
END = '    /* ---------- Galleria ---------- */'


def pct(seconds: float, cycle: float) -> str:
    value = round(seconds / cycle * 100, 3)
    return f'{value:g}%'


def block() -> str:
    out = [
        START,
        '     * Una foto ogni 6 secondi, con 1,2 secondi di dissolvenza. Niente zoom: durante le animazioni',
        '     * di scala i browser disegnano le foto con una resa veloce e meno nitida.',
        "     * La prima foto resta sotto, ferma al suo posto: le altre le passano sopra una alla volta e",
        "     * l'ultima, sparendo, la scopre di nuovo. Il pulsante sulla foto ferma tutto (criterio WCAG 2.2.2).",
        '     * Con n foto il giro dura n × 6 secondi; la foto k (contando le foto in più da 1) parte dopo',
        '     * (k − 1) × 6 secondi: per 4,8 s c\'è ma è trasparente, poi compare in 1,2 s, resta 6 s e',
        '     * sparisce in 1,2 s mentre sopra c\'è già la successiva.',
        '     * Le foto in più hanno loading="lazy" e restano in display: none finché non tocca a loro, così',
        '     * la home non scarica tutte le foto subito ma ognuna qualche secondo prima che compaia.',
        '     * In attesa del suo turno ogni foto è già in display: none grazie al primo fotogramma',
        '     * (animation-fill-mode: backwards): non nella regola di base, perché su un elemento in',
        '     * display: none il browser non fa partire le animazioni. I browser che non sanno animare',
        '     * display le mostrano sempre (trasparenti) e le scaricano tutte all\'inizio, come prima.',
        f'     * Generato da scripts/sviluppo/foto-che-si-alternano.py (da 2 a {MAX_FOTO} foto): non modificare a mano.',
        '     */',
        '    .slides__item--extra {',
        '        animation-timing-function: linear;',
        '        animation-iteration-count: infinite;',
        '        will-change: opacity;',
        '    }',
        '',
        '    /* Più specifici delle regole di site.css che nascondono foto in più e pulsante. */',
        '    .slides .slides__item--extra {',
        '        display: block;',
        '        opacity: 0;',
        '    }',
        '',
        '    .opening__photo .slides__pause {',
        '        display: flex;',
        '    }',
        '',
        '    /* La casella resta nascosta alla vista ma raggiungibile da tastiera solo qui. */',
        '    .opening__photo .slides__pause-input {',
        '        display: block;',
        '    }',
        '',
        '    .slides__pause-input:checked ~ .slides .slides__item {',
        '        animation-play-state: paused;',
        '    }',
        '',
    ]
    for child in range(2, MAX_FOTO + 1):
        out += [f'    .slides__item:nth-child({child}) {{', f'        animation-delay: {(child - 2) * T:g}s;', '    }', '']

    # Con due foto la foto in più è sempre presente (non c'è niente da scaricare dopo) e il suo giro
    # di 12 s è più corto della sua finestra di 13,2 s: parte direttamente alla dissolvenza.
    c = 2 * T
    out += [
        '    @keyframes uc-slide-2 {',
        '        0% { opacity: 0; }',
        f'        {pct(F, c)} {{ opacity: 1; }}',
        f'        {pct(F + T, c)} {{ opacity: 1; }}',
        f'        {pct(2 * F + T, c)} {{ opacity: 0; }}',
        '        100% { opacity: 0; }',
        '    }',
        '',
        '    .slides--n2 .slides__item--extra {',
        '        animation-name: uc-slide-2;',
        f'        animation-duration: {c:g}s;',
        f'        animation-delay: {P:g}s;',
        '        animation-fill-mode: both;',
        '    }',
        '',
    ]
    # Dalla terza foto le foto in più esistono solo nella loro finestra (dove serve, cioè quasi ovunque).
    for n in range(3, MAX_FOTO + 1):
        c = n * T
        gone = P + 2 * F + T
        out += [
            f'    @keyframes uc-slide-{n} {{',
            '        0% { display: none; opacity: 0; }',
            f'        {pct(P, c)} {{ display: block; opacity: 0; }}',
            f'        {pct(P + F, c)} {{ display: block; opacity: 1; }}',
            f'        {pct(P + F + T, c)} {{ display: block; opacity: 1; }}',
            f'        {pct(gone, c)} {{ display: block; opacity: 0; }}',
            f'        {pct(gone + 0.05, c)} {{ display: none; opacity: 0; }}',
            '        100% { display: none; opacity: 0; }',
            '    }',
            '',
            f'    .slides--n{n} .slides__item--extra {{',
            f'        animation-name: uc-slide-{n};',
            f'        animation-duration: {c:g}s;',
            '        animation-fill-mode: backwards;',
            '    }',
            '',
        ]
    return '\n'.join(out)


def main() -> None:
    css = CSS.read_text()
    start = css.index(START)
    end = css.index(END)
    CSS.write_text(css[:start] + block() + css[end:])


if __name__ == '__main__':
    main()
