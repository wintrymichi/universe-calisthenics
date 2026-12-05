<?php

namespace App\Content;

/**
 * Definizione dei contenuti modificabili: tipi di sezione delle pagine e schede dei dati
 * (abbonamenti, orari, allenatori, impostazioni).
 */
final class Blueprints
{
    public const PLAN_GROUPS = [
        'abbonamenti' => 'Abbonamenti',
        'kids' => 'Kids',
        'ingressi' => 'Ingressi',
        'personal' => 'Personal training',
        'extra' => 'Altro',
    ];

    public const DAYS = [
        '1' => 'Lunedì',
        '2' => 'Martedì',
        '3' => 'Mercoledì',
        '4' => 'Giovedì',
        '5' => 'Venerdì',
        '6' => 'Sabato',
        '7' => 'Domenica',
    ];

    /**
     * Tipi di sezione disponibili per le pagine.
     *
     * @return array<string, array{label: string, help: string}>
     */
    public static function sectionTypes(): array
    {
        return [
            'apertura' => ['label' => 'Apertura con foto', 'help' => 'Foto grande con il titolo della pagina e, accanto, le lezioni della settimana. La foto può cambiare da sola tra più foto.'],
            'testo' => ['label' => 'Testo', 'help' => 'Un titolo e un testo.'],
            'foto_testo' => ['label' => 'Foto e testo', 'help' => 'Una foto accanto a un testo.'],
            'elenco' => ['label' => 'Elenco numerato', 'help' => 'Voci numerate con titolo e descrizione.'],
            'orari' => ['label' => 'Orari dei corsi', 'help' => 'La tabella dei corsi della settimana, presa da "Orari".'],
            'abbonamenti' => ['label' => 'Abbonamenti', 'help' => 'I piani presi da "Abbonamenti e prezzi".'],
            'allenatori' => ['label' => 'Allenatori', 'help' => 'Gli allenatori presi da "Allenatori".'],
            'galleria' => ['label' => 'Galleria di foto', 'help' => 'Le foto della palestra in una griglia: toccandone una si apre grande. Senza foto la sezione non compare sul sito.'],
            'contatti' => ['label' => 'Dove siamo e contatti', 'help' => 'Indirizzo, come arrivare e orari di apertura, presi da "Contatti e impostazioni".'],
            'modulo' => ['label' => 'Modulo per scriverci', 'help' => 'Il modulo con cui i visitatori mandano un messaggio alla palestra. I messaggi arrivano in "Messaggi".'],
            'domande' => ['label' => 'Domande frequenti', 'help' => 'Domande e risposte.'],
            'invito' => ['label' => 'Riquadro scuro', 'help' => 'Un breve messaggio in evidenza, con un link.'],
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function section(string $type): array
    {
        return match ($type) {
            'apertura' => [
                Field::text('titolo', 'Titolo', required: true, max: 90),
                Field::textarea('testo', 'Testo sotto il titolo', max: 400),
                Field::image('immagine', 'Foto'),
                Field::images('altre_foto', 'Altre foto che si alternano con la prima', maxItems: 47, help: 'Facoltative, fino a 47. Se ne scegli almeno una, la foto grande cambia da sola ogni 6 secondi con una dissolvenza, nell\'ordine in cui le vedi qui (le foto nuove vanno in fondo). Ogni foto si scarica solo poco prima di comparire, quindi anche tante foto non rallentano la home. Chi ha chiesto al telefono o al computer di ridurre le animazioni vede solo la prima.'),
                Field::checkbox('mostra_lezioni', 'Mostra accanto le lezioni della settimana', default: true),
                Field::textarea('invito', 'Testo sotto le lezioni', max: 300, help: 'Per esempio come prenotare la prima lezione.'),
            ],
            'testo' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::richtext('testo', 'Testo', required: true),
            ],
            'foto_testo' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::richtext('testo', 'Testo', required: true),
                Field::image('immagine', 'Foto'),
                Field::select('lato', 'Foto a', ['sinistra' => 'Sinistra', 'destra' => 'Destra']),
            ],
            'elenco' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::repeater('voci', 'Voci', [
                    Field::text('titolo', 'Titolo della voce', required: true, max: 90),
                    Field::textarea('testo', 'Descrizione', max: 600),
                ], maxItems: 12),
            ],
            'orari' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::textarea('testo', 'Testo sopra la tabella', max: 600),
                Field::checkbox('mostra_apertura', 'Mostra anche gli orari di apertura'),
            ],
            'abbonamenti' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::textarea('testo', 'Testo sopra i piani', max: 600),
                Field::select('gruppo', 'Quali piani', ['tutti' => 'Tutti'] + self::PLAN_GROUPS),
                Field::select('stile', 'Come mostrarli', ['completo' => 'Completo, con cosa comprende', 'tabella' => 'Tabella riassuntiva']),
                Field::text('link_testo', 'Testo del link sotto i piani', max: 80, width: 'half'),
                Field::url('link_url', 'Indirizzo del link', help: 'Per esempio /abbonamenti'),
            ],
            'allenatori' => [
                Field::text('titolo', 'Titolo', max: 90),
            ],
            'galleria' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::textarea('testo', 'Testo sopra le foto', max: 400),
                Field::images('scelte', 'Foto', maxItems: 48, help: 'Spunta le foto da mostrare, oppure caricane di nuove. Sul sito compaiono nell\'ordine in cui le vedi qui (le foto nuove vanno in fondo); toccandone una si apre grande e si può passare alle altre. La descrizione di ogni foto (per chi non vede) si scrive in «Immagini».'),
                Field::repeater('foto', 'Foto con didascalia', [
                    Field::image('immagine', 'Foto'),
                    Field::text('didascalia', 'Didascalia', max: 140),
                ], maxItems: 24),
            ],
            'contatti' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::textarea('testo', 'Testo', max: 600),
                Field::image('immagine', 'Foto'),
                Field::checkbox('mostra_apertura', 'Mostra gli orari di apertura', default: true),
            ],
            'modulo' => [
                Field::text('titolo', 'Titolo', max: 90, help: 'Se resta vuoto: "Scrivici".'),
                Field::textarea('testo', 'Testo sopra il modulo', max: 400),
            ],
            'domande' => [
                Field::text('titolo', 'Titolo', max: 90),
                Field::repeater('voci', 'Domande', [
                    Field::text('domanda', 'Domanda', required: true, max: 200),
                    Field::textarea('risposta', 'Risposta', required: true, max: 1500),
                ], maxItems: 30),
            ],
            'invito' => [
                Field::text('titolo', 'Titolo', required: true, max: 90),
                Field::textarea('testo', 'Testo', max: 400),
                Field::text('link_testo', 'Testo del link', max: 80, width: 'half'),
                Field::url('link_url', 'Indirizzo del link', help: 'Per esempio tel:+41782154588 oppure /contatti'),
            ],
            default => [],
        };
    }

    /**
     * Dati di una pagina, esclusi i contenuti delle sezioni. La home non ha voce nel menu:
     * ci porta il logo.
     *
     * @return array<int, Field>
     */
    public static function pageMeta(bool $home = false): array
    {
        if ($home) {
            return [
                Field::text('titolo', 'Titolo della pagina', required: true, max: 80, help: 'Per la home, la scheda del browser mostra il nome della palestra.'),
                Field::textarea('descrizione', 'Descrizione per Google', max: 300, help: 'Una o due frasi su cosa trova chi apre il sito.'),
            ];
        }

        return [
            Field::text('titolo', 'Titolo della pagina', required: true, max: 80, help: 'Compare nel menu e nella scheda del browser.'),
            Field::textarea('descrizione', 'Descrizione per Google', max: 300, help: 'Una o due frasi su cosa trova chi apre la pagina.'),
            Field::checkbox('nel_menu', 'Mostra nel menu in alto', default: true),
            Field::number('ordine_menu', 'Posizione nel menu', max: 99),
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function plan(): array
    {
        return [
            Field::text('nome', 'Nome', required: true, max: 90),
            Field::select('gruppo', 'Gruppo', self::PLAN_GROUPS, width: 'half'),
            Field::text('durata', 'Durata', max: 60, help: 'Per esempio "12 mesi" o "10 ingressi".', width: 'half'),
            Field::textarea('descrizione', 'Descrizione breve', max: 400),
            Field::repeater('varianti', 'Prezzi', [
                Field::text('etichetta', 'Per chi', max: 60, help: 'Per esempio "Prezzo pieno" o "Studenti". Il primo prezzo è quello in evidenza: metti prima il prezzo pieno.', width: 'half'),
                Field::money('prezzo', 'Prezzo (CHF)', required: true, width: 'half'),
                Field::number('rate_numero', 'Numero di rate', max: 24),
                Field::money('rate_importo', 'Importo rata (CHF)'),
                Field::money('rate_totale', 'Totale a rate (CHF)'),
            ], maxItems: 6, blankRows: 1),
            Field::lines('comprende', 'Cosa comprende'),
            Field::textarea('condizioni', 'Condizioni', max: 1200, help: 'Rinnovo, sospensione, disdetta, validità.'),
            Field::text('nastro', 'Scritta in evidenza', max: 30, help: 'Facoltativa, per esempio "Il più scelto". Se la scrivi, il riquadro sul sito è messo in risalto.'),
            Field::checkbox('visibile', 'Visibile sul sito', default: true),
            Field::checkbox('da_verificare', 'Da verificare', help: 'Sul sito compare l\'avviso "da verificare" finché non togli la spunta.'),
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function scheduleItem(): array
    {
        return [
            Field::select('giorno', 'Giorno', self::DAYS, width: 'third'),
            Field::time('inizio', 'Inizio', required: true),
            Field::time('fine', 'Fine', required: true),
            Field::text('corso', 'Corso', required: true, max: 90),
            Field::text('istruttore', 'Allenatore', max: 60, width: 'half'),
            Field::number('posti', 'Posti', max: 200),
            Field::text('note', 'Note', max: 140),
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function scheduleDocument(): array
    {
        return [
            Field::textarea('nota', 'Nota sotto la tabella', max: 300),
            Field::checkbox('da_verificare', 'Orari da verificare', help: 'Sul sito compare l\'avviso "da verificare".'),
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function trainer(): array
    {
        return [
            Field::text('nome', 'Nome', required: true, max: 60),
            Field::image('foto', 'Foto'),
            Field::textarea('bio', 'Chi è', max: 900, help: 'Due o tre righe: da quanto allena, cosa segue in palestra.'),
        ];
    }

    /**
     * @return array<int, Field>
     */
    public static function settings(): array
    {
        return [
            Field::text('nome', 'Nome della palestra', required: true, max: 80),
            Field::text('indirizzo', 'Indirizzo', required: true, max: 120, width: 'half'),
            Field::text('cap_citta', 'CAP e località', required: true, max: 80, width: 'half'),
            Field::text('telefono', 'Telefono', max: 40, width: 'half'),
            Field::email('email', 'Email', width: 'half'),
            Field::email('email_messaggi', 'Email che riceve i messaggi del modulo', help: 'Ogni messaggio scritto con il modulo del sito arriva anche qui. Se resta vuota si usa l\'email qui sopra. I messaggi restano comunque nel pannello, in "Messaggi".'),
            Field::textarea('come_arrivare', 'Come arrivare', max: 600),
            Field::url('mappa_url', 'Link alla mappa'),
            Field::repeater('orari_apertura', 'Orari di apertura', [
                Field::text('giorni', 'Giorni', required: true, max: 40, width: 'half'),
                Field::text('orario', 'Orario', required: true, max: 40, width: 'half'),
            ], maxItems: 7, blankRows: 1),
            Field::textarea('nota_orari', 'Nota sugli orari', max: 300),
            Field::checkbox('orari_da_verificare', 'Orari di apertura da verificare', help: 'Sul sito compare l\'avviso "da verificare" accanto agli orari di apertura finché non togli la spunta.'),
            Field::url('instagram', 'Instagram'),
            Field::url('facebook', 'Facebook'),
            Field::text('google_analytics', 'ID di Google Analytics o Tag Manager', max: 600, help: 'L\'ID di misurazione di Google Analytics, che inizia con "G-", oppure l\'ID del contenitore di Google Tag Manager, che inizia con "GTM-". Puoi anche incollare lo snippet intero di Google: il sito tiene solo l\'ID. Dopo il salvataggio ricordati di pubblicare. Se c\'è, le pagine del sito pubblico caricano Google Analytics; le visite degli amministratori collegati e le anteprime non vengono contate. Lascialo vuoto per non usarlo. L\'informativa privacy lo descrive nella sezione «Statistiche delle visite».'),
        ];
    }

    /**
     * Scheda di allenamento di un cliente.
     *
     * @return array<int, Field>
     */
    public static function workoutPlan(): array
    {
        return [
            Field::text('title', 'Titolo', required: true, max: 120, help: 'Per esempio "Ottobre 2026".'),
            Field::date('starts_on', 'Valida dal'),
            Field::date('ends_on', 'Valida fino al'),
            Field::text('trainer', 'Allenatore', max: 60),
            Field::textarea('notes', 'Note per il cliente', max: 2000, help: 'Facoltative: compaiono sopra il PDF.'),
        ];
    }
}
