<?php

namespace Database\Seeders;

use App\Content\Documents;
use App\Content\PageEditor;
use App\Models\ContentEntry;
use Illuminate\Database\Seeder;

/**
 * Contenuti iniziali del sito, ripresi dal sito attuale (universecalisthenics.ch, ottobre 2026).
 * Da dicembre 2026 nessun contenuto è segnato "da verificare" e non ci sono segnaposto tra parentesi
 * quadre: dove un dato non c'era, il campo resta vuoto (la palestra ha chiesto di togliere i segni).
 *
 * Un contenuto che esiste già non viene toccato: il seeder si può rilanciare senza perdere modifiche.
 */
class ContentSeeder extends Seeder
{
    private const PHONE = '078 215 45 88';

    private const EMAIL = 'universecalisthenics@gmail.com';

    public function run(): void
    {
        $this->put(Documents::SETTINGS, ContentEntry::TYPE_DATA, $this->settings());
        $this->put(Documents::PLANS, ContentEntry::TYPE_DATA, $this->plans());
        $this->put(Documents::SCHEDULE, ContentEntry::TYPE_DATA, $this->schedule());
        $this->put(Documents::TRAINERS, ContentEntry::TYPE_DATA, $this->trainers());

        $this->put(ContentEntry::pageKey('home'), ContentEntry::TYPE_PAGE, $this->home());
        $this->put(ContentEntry::pageKey('abbonamenti'), ContentEntry::TYPE_PAGE, $this->subscriptionsPage());
        $this->put(ContentEntry::pageKey('orari'), ContentEntry::TYPE_PAGE, $this->schedulePage());
        $this->put(ContentEntry::pageKey('contatti'), ContentEntry::TYPE_PAGE, $this->contactPage());
        $this->put(ContentEntry::pageKey('privacy'), ContentEntry::TYPE_PAGE, $this->privacyPage());

        // Il racconto del vecchio sito resta in bozza: va riletto prima di pubblicarlo.
        $this->put(ContentEntry::pageKey('chi-siamo'), ContentEntry::TYPE_PAGE, $this->aboutPage(), publish: false);
    }

    private function put(string $key, string $type, array $data, bool $publish = true): void
    {
        if (ContentEntry::where('key', $key)->exists()) {
            $this->command?->line("  {$key}: esiste già, lasciato com'è.");

            return;
        }

        $entry = ContentEntry::create(['key' => $key, 'type' => $type]);

        if (! $publish) {
            $entry->saveDraft($data);

            return;
        }

        $entry->forceFill(['published' => $data, 'published_at' => now()])->save();
        $entry->revisions()->create(['data' => $data, 'published_at' => now()]);
    }

    private function settings(): array
    {
        return [
            'nome' => 'Universe Calisthenics',
            'indirizzo' => 'Via Carzo 20',
            'cap_citta' => '6900 Paradiso',
            'telefono' => self::PHONE,
            'email' => self::EMAIL,
            'come_arrivare' => "In auto: uscita autostradale Lugano Sud; vicino alla palestra ci sono parcheggi blu con disco orario.\nCon i mezzi pubblici: autobus linea 1, fermata «Carzo», a 5 minuti a piedi dalla stazione di Paradiso.",
            'mappa_url' => 'https://maps.google.com/?q=UniverseCalisthenics+Via+Carzo+20+6900+Paradiso+Svizzera',
            'orari_apertura' => [
                ['giorni' => 'Lunedì–venerdì', 'orario' => '8:00–21:30'],
                ['giorni' => 'Sabato', 'orario' => '10:00–17:30'],
                ['giorni' => 'Domenica', 'orario' => 'Chiuso'],
            ],
            'nota_orari' => null,
            'orari_da_verificare' => false,
            'instagram' => 'https://www.instagram.com/universecalisthenics',
            'facebook' => 'https://www.facebook.com/universecalisthenics',
        ];
    }

    /**
     * I 17 piani di /api/subscriptions.php. I piani "studenti" diventano un secondo prezzo
     * dello stesso abbonamento. Le liste "cosa comprende" sono quelle che il vecchio sito
     * mostrava in base al nome del piano, senza le frasi pubblicitarie: vanno controllate una
     * per una. Dove il vecchio sito aveva solo un testo generico c'è un segnaposto.
     */
    private function plans(): array
    {
        $ultimate = [
            'Accesso illimitato a tutti i corsi',
            'Personal training incluso (2 sessioni/mese)',
            'Accesso prioritario agli eventi',
            'Piano nutrizionale personalizzato',
            'App mobile per tracking progressi',
            'Consultazioni mensili con istruttore',
        ];
        $premium = [
            'Accesso a corsi avanzati',
            'Personal training (1 sessione/mese)',
            'Partecipazione a workshop',
            'Piano di allenamento personalizzato',
            'Supporto tecnico dedicato',
        ];
        $kids = [
            'Corsi per bambini dai 6 ai 14 anni',
            'Istruttori specializzati',
            'Sviluppo di coordinazione e forza',
        ];
        $other = [];
        $conditions = null;
        $validity = null;

        return ['items' => [
            $this->plan('Ultimate plan', 'abbonamenti', '12 mesi', 'Accesso illimitato a tutti i corsi per 12 mesi.', [
                ['Prezzo pieno', 990, 3, 350, 1050],
                ['Studenti', 890, 3, 320, 960],
            ], $ultimate, $conditions),
            $this->plan('Ultimate plan con scheda personalizzata', 'abbonamenti', '12 mesi', 'Ultimate plan con scheda personalizzata inclusa.', [
                ['Prezzo pieno', 1350, 4, 350, 1400],
                ['Studenti', 1250, 4, 320, 1280],
            ], [...$ultimate, 'Scheda di allenamento personalizzata'], $conditions),
            $this->plan('Premium plan', 'abbonamenti', '6 mesi', 'Piano avanzato per atleti esperti.', [
                ['Prezzo pieno', 590, 2, 320, 640],
                ['Studenti', 530, 2, 290, 580],
            ], $premium, $conditions),
            $this->plan('Classic plan', 'abbonamenti', '3 mesi', 'Piano classico per 3 mesi.', [
                ['Prezzo pieno', 470, 3, 158, 474],
                ['Studenti', 420, 3, 140, 420],
            ], $other, $conditions),
            $this->plan('Kids plan, 1 volta a settimana', 'kids', '12 mesi', 'Dedicato ai bambini dai 6 ai 14 anni: una lezione alla settimana.', [
                [null, 350],
            ], $kids, $conditions),
            $this->plan('Kids plan, 2 volte a settimana', 'kids', '12 mesi', 'Dedicato ai bambini dai 6 ai 14 anni: due lezioni alla settimana.', [
                [null, 500],
            ], $kids, $conditions),
            $this->plan('Entrata singola', 'ingressi', '1 ingresso', 'Singolo accesso giornaliero.', [[null, 30]], [
                'Accesso giornaliero singolo',
                'Accesso a tutti i corsi del giorno',
                'Nessun vincolo temporale',
            ], $validity),
            $this->plan('10 ingressi', 'ingressi', '10 ingressi', 'Pacchetto di 10 ingressi.', [[null, 200]], [
                'Validità estesa nel tempo',
                'Costa meno di 10 ingressi singoli',
            ], $validity),
            $this->plan('20 ingressi', 'ingressi', '20 ingressi', 'Pacchetto di 20 ingressi.', [[null, 350]], [
                'Validità estesa nel tempo',
                'Il prezzo per ingresso più basso',
            ], $validity),
            $this->plan('Lezione personal singola', 'personal', '1 lezione', 'Singola lezione con un personal trainer.', [[null, 50]], $other, $validity),
            $this->plan('20 lezioni personal', 'personal', '20 lezioni', 'Pacchetto di 20 lezioni personal.', [[null, 900]], $other, $validity),
            $this->plan('50 lezioni personal', 'personal', '50 lezioni', 'Pacchetto di 50 lezioni personal.', [[null, 2000]], $other, $validity),
            $this->plan('Scheda personalizzata', 'extra', null, 'Scheda di allenamento personalizzata.', [[null, 60]], $other, null),
        ]];
    }

    /**
     * @param  array<int, array{0: ?string, 1: int, 2?: int, 3?: int, 4?: int}>  $prices  etichetta, prezzo, rate, importo rata, totale a rate
     */
    private function plan(string $name, string $group, ?string $duration, string $description, array $prices, array $includes, ?string $conditions): array
    {
        return [
            'id' => PageEditor::newId('i'),
            'nome' => $name,
            'gruppo' => $group,
            'durata' => $duration,
            'descrizione' => $description,
            'varianti' => array_map(fn (array $price) => [
                'etichetta' => $price[0],
                'prezzo' => $price[1],
                'rate_numero' => $price[2] ?? null,
                'rate_importo' => $price[3] ?? null,
                'rate_totale' => $price[4] ?? null,
            ], $prices),
            'comprende' => $includes,
            'condizioni' => $conditions,
            'visibile' => true,
            'da_verificare' => false,
        ];
    }

    /**
     * Le lezioni pubblicate dal vecchio sito (settimana del 23 marzo 2026), come orario settimanale.
     */
    private function schedule(): array
    {
        $course = 'Calisthenics base / Functional training / Fat burning';
        $lesson = fn (string $day, string $from, string $to, string $trainer) => [
            'id' => PageEditor::newId('i'),
            'giorno' => $day,
            'inizio' => $from,
            'fine' => $to,
            'corso' => $course,
            'istruttore' => $trainer,
            'posti' => 5,
            'note' => null,
        ];

        return [
            'items' => [
                $lesson('1', '18:30', '19:30', 'Stefano'),
                $lesson('2', '06:30', '07:30', 'Patrick'),
                $lesson('3', '18:30', '19:30', 'Stefano'),
                $lesson('5', '06:30', '07:30', 'Patrick'),
                $lesson('6', '10:00', '11:00', 'Patrick'),
            ],
            'nota' => null,
            'da_verificare' => false,
        ];
    }

    private function trainers(): array
    {
        return ['items' => [
            ['id' => PageEditor::newId('i'), 'nome' => 'Patrick', 'foto' => null, 'bio' => null],
            ['id' => PageEditor::newId('i'), 'nome' => 'Stefano', 'foto' => null, 'bio' => null],
        ]];
    }

    private function home(): array
    {
        return $this->page('Home', 'Palestra di calisthenics a Paradiso: corsi di gruppo, lezioni personal e schede di allenamento. Via Carzo 20, 6900 Paradiso.', false, 0, [
            $this->section('apertura', [
                'titolo' => 'Calisthenics a Paradiso',
                'testo' => 'Corsi di gruppo, lezioni personal e schede di allenamento. Via Carzo 20, a 5 minuti a piedi dalla stazione di Paradiso.',
                'immagine' => null,
                'mostra_lezioni' => true,
                'invito' => 'La prova in palestra è gratuita. Per prenotarla chiama o scrivi al '.self::PHONE.'.',
            ]),
            $this->section('foto_testo', [
                'titolo' => 'La palestra',
                'testo' => '<p>Universe Calisthenics nasce dalla prima società sportiva di calisthenics in Ticino. I corsi sono per tutti i livelli, e c\'è un abbonamento per i bambini dai 6 ai 14 anni.</p>',
                'immagine' => null,
                'lato' => 'sinistra',
            ]),
            $this->section('abbonamenti', [
                'titolo' => 'Abbonamenti',
                'testo' => null,
                'gruppo' => 'tutti',
                'stile' => 'tabella',
                'link_testo' => 'Cosa comprende ogni abbonamento e le condizioni',
                'link_url' => '/abbonamenti',
            ]),
            $this->section('allenatori', ['titolo' => 'Allenatori']),
            $this->section('galleria', self::homeGallerySection()),
            $this->section('contatti', [
                'titolo' => 'Dove siamo',
                'testo' => null,
                'immagine' => null,
                'mostra_apertura' => true,
            ]),
        ]);
    }

    private function subscriptionsPage(): array
    {
        return $this->page('Abbonamenti', 'Prezzi e condizioni di abbonamenti, ingressi e lezioni personal di Universe Calisthenics a Paradiso.', true, 10, [
            $this->section('abbonamenti', [
                'titolo' => 'Prezzi',
                'testo' => "Prezzi in franchi svizzeri. Gli abbonamenti si possono pagare anche a rate.",
                'gruppo' => 'tutti',
                'stile' => 'completo',
                'link_testo' => null,
                'link_url' => null,
            ]),
            $this->section('invito', [
                'titolo' => 'Prova gratuita',
                'testo' => 'Prima di iscriverti puoi provare un allenamento in palestra. Chiama o scrivi al '.self::PHONE.'.',
                'link_testo' => 'Dove siamo',
                'link_url' => '/contatti',
            ]),
        ]);
    }

    private function schedulePage(): array
    {
        return $this->page('Orari', 'Orari dei corsi di calisthenics a Paradiso, giorno per giorno, e orari di apertura della palestra.', true, 20, [
            $this->section('orari', [
                'titolo' => 'Orari dei corsi',
                'testo' => "Lezioni di gruppo di calisthenics base, functional training e fat burning, al massimo 5 persone per lezione.",
                'mostra_apertura' => true,
            ]),
        ]);
    }

    private function contactPage(): array
    {
        return $this->page('Contatti', 'Indirizzo, telefono, email e orari di Universe Calisthenics, Via Carzo 20, 6900 Paradiso.', true, 30, [
            $this->section('contatti', [
                'titolo' => 'Dove siamo',
                'testo' => 'Al telefono rispondiamo dal lunedì al sabato; alle email entro 24 ore.',
                'immagine' => null,
                'mostra_apertura' => true,
            ]),
            $this->section('modulo', self::contactFormSection()),
        ]);
    }

    /**
     * Galleria della home: nasce vuota e sul sito non compare finché non si scelgono le foto.
     * Pubblico perché lo usa anche la migrazione che la aggiunge ai siti già installati.
     *
     * @return array<string, mixed>
     */
    public static function homeGallerySection(): array
    {
        return [
            'titolo' => 'La palestra in foto',
            'testo' => null,
            'scelte' => [],
            'foto' => [],
        ];
    }

    /**
     * Contenuto della sezione «Modulo per scriverci» della pagina Contatti. Pubblico perché lo usa
     * anche la migrazione che aggiunge il modulo ai siti già installati.
     *
     * @return array<string, mixed>
     */
    public static function contactFormSection(): array
    {
        return [
            'titolo' => 'Scrivici',
            'testo' => 'Hai domande sui corsi o sugli abbonamenti, o vuoi prenotare una lezione di prova? Scrivici qui e ti rispondiamo il prima possibile.',
        ];
    }

    private function privacyPage(): array
    {
        return $this->page('Privacy', 'Come Universe Calisthenics tratta i dati di chi visita il sito e dei clienti dell\'area riservata.', false, 90, [
            $this->section('testo', [
                'titolo' => 'Informativa sulla privacy',
                'testo' => self::privacyText(),
            ]),
        ]);
    }

    /**
     * Modifiche all'informativa per il modulo di contatto (novembre 2026), come [testo di prima =>
     * testo nuovo]. Le usa la migrazione che aggiorna i siti già installati.
     */
    public const PRIVACY_CONTACT_FORM_CHANGES = [
        'Attraverso il sito non raccogliamo altri dati: niente telefono, data di nascita, indirizzo o dati di pagamento.</p>'
            => 'Per l\'area clienti non raccogliamo altri dati: niente telefono, data di nascita, indirizzo o dati di pagamento.</p>',
        '<p>Il sito non ha un modulo di contatto. Se ci scrivi un\'email, ci telefoni o ci scrivi sui social, usiamo i tuoi dati solo per risponderti. [Da completare: per quanto tempo la palestra tiene email e messaggi ricevuti]</p>'
            => '<p>Se ci scrivi con il modulo «Scrivici» del sito, riceviamo il tuo nome, la tua email e il messaggio, più il telefono e l\'oggetto se li indichi, e l\'argomento che scegli. Li usiamo solo per risponderti. Il messaggio resta nel pannello del sito, dove lo vedono solo gli amministratori della palestra, e arriva anche alla casella email della palestra. Nel pannello si cancella da solo dopo 12 mesi.</p><p>Il modulo non usa cookie e il sito non salva il tuo indirizzo IP con il messaggio. Contro lo spam conta, per al massimo un giorno, quanti messaggi arrivano dalla stessa connessione, usando un\'impronta cifrata dell\'indirizzo IP.</p><p>Se ci scrivi un\'email, ci telefoni o ci scrivi sui social, usiamo i tuoi dati solo per risponderti. [Da completare: per quanto tempo la palestra tiene le email e i messaggi ricevuti nella sua casella e sui social]</p>',
        '<li>Per la sicurezza del sito e degli account:'
            => '<li>Per risponderti quando ci scrivi, anche con il modulo di contatto (interesse legittimo a rispondere a chi ci contatta e, se vuoi iscriverti, preparazione del contratto).</li><li>Per la sicurezza del sito e degli account:',
        '<li>invio delle email per la password:'
            => '<li>invio delle email per la password e degli avvisi dei messaggi del modulo di contatto:',
        '<li>Registri degli errori del sito: 30 giorni.</li>'
            => '<li>Messaggi scritti con il modulo di contatto: 12 mesi nel pannello, poi si cancellano da soli.</li><li>Registri degli errori del sito: 30 giorni.</li>',
    ];

    /**
     * Modifiche all'informativa per Google Analytics (dicembre 2026), come [testo di prima => testo nuovo].
     * Le usa la migrazione che aggiorna i siti già installati.
     */
    public const PRIVACY_ANALYTICS_CHANGES = [
        '<p>Chi visita il sito non riceve cookie. Solo chi apre'
            => '<p>Il sito in sé non dà cookie a chi lo visita, a parte quelli di Google Analytics descritti qui sotto. Solo chi apre',
        'Non usiamo cookie di statistica o di pubblicità, strumenti di analisi, mappe o video incorporati; i caratteri tipografici arrivano dal nostro server e non da servizi esterni.</p>'
            => 'Non usiamo cookie di pubblicità, mappe o video incorporati; i caratteri tipografici arrivano dal nostro server e non da servizi esterni.</p><h3>Statistiche delle visite (Google Analytics)</h3><p>Per sapere quante persone visitano il sito e quali pagine leggono usiamo Google Analytics, un servizio di Google Ireland Limited. Google salva nel browser dei cookie (_ga, fino a 2 anni) e riceve dati sulla visita, come le pagine viste, il tipo di browser e di dispositivo e la zona approssimativa; i dati possono arrivare anche a Google LLC negli Stati Uniti. Noi vediamo solo numeri riassunti, non chi sei. Puoi bloccare questi cookie dalle impostazioni del browser o con il <a href="https://tools.google.com/dlpage/gaoptout?hl=it">componente di disattivazione di Google Analytics</a>. Come Google tratta i dati: <a href="https://policies.google.com/privacy?hl=it">informativa privacy di Google</a> e <a href="https://policies.google.com/technologies/partner-sites?hl=it">come Google usa i dati dei siti che usano i suoi servizi</a>.</p>',
        '<li>controllo delle password rubate:'
            => '<li>statistiche delle visite: Google Analytics (Google Ireland Limited, con possibile trasferimento a Google LLC negli Stati Uniti).</li><li>controllo delle password rubate:',
        '<li>Per le indicazioni sulla salute nelle schede:'
            => '<li>Per le statistiche delle visite con Google Analytics: interesse legittimo a capire quali pagine servono a chi visita il sito e a migliorarlo. Puoi opporti bloccando i cookie come spiegato sopra.</li><li>Per le indicazioni sulla salute nelle schede:',
    ];

    /**
     * Dati completati nell'informativa (dicembre 2026), come [testo di prima => testo nuovo]: titolare dal
     * registro di commercio (Zefix), Hostpoint per hosting, backup ed email, Gmail per la casella della
     * palestra, garanzia per gli Stati Uniti, data, e le risposte di michi su consulente (nessuno), consenso a voce per la
     * salute, email e messaggi tenuti un anno e account cancellati a mano un anno dopo la fine dell'abbonamento. Le usa la migrazione che aggiorna i siti già installati.
     */
    public const PRIVACY_COMPLETION_CHANGES = [
        '<p>Universe Calisthenics, Via Carzo 20, 6900 Paradiso, <a href="mailto:'.self::EMAIL.'">'.self::EMAIL.'</a>, telefono <a href="tel:+41782154588">'.self::PHONE.'</a>. [Da completare: nome della persona o ragione sociale del titolare del trattamento, ed eventuale numero IDI]</p>'
            => '<p>Universe Calisthenics Sagl, iscritta nel registro di commercio del Cantone Ticino con il numero IDI CHE-410.565.116, sede legale in Via al Fiume 4, 6962 Viganello. La palestra è in Via Carzo 20, 6900 Paradiso. Email <a href="mailto:'.self::EMAIL.'">'.self::EMAIL.'</a>, telefono <a href="tel:+41782154588">'.self::PHONE.'</a>.</p>',
        'e non li usiamo per capire chi sei. [Da completare: per quanti giorni l\'hosting conserva questi registri]</p>'
            => 'e non li usiamo per capire chi sei. Questi registri li tiene il nostro fornitore di hosting, Hostpoint, che di regola li conserva al massimo sei mesi e poi li cancella da solo.</p>',
        '<li>hosting del sito e dei backup: [Da completare: nome del fornitore di hosting e paese dei server]</li>'
            => '<li>hosting del sito e dei backup: Hostpoint AG, Rapperswil-Jona, con server in Svizzera.</li>',
        'contatto: [Da completare: servizio email usato e paese dei server]</li>'
            => 'contatto: il server di posta di Hostpoint, in Svizzera.</li><li>casella email della palestra, dove arrivano le tue email e gli avvisi dei messaggi del modulo di contatto: Gmail, un servizio di Google.</li>',
        '<p>[Da completare: se hosting o servizio email hanno server fuori dalla Svizzera e dallo Spazio economico europeo, indicare il paese e la garanzia usata, per esempio le clausole contrattuali standard]</p>'
            => '<p>Il sito, i backup e l\'invio delle email restano in Svizzera. I dati di Google Analytics e le email che arrivano nella casella Gmail della palestra possono essere trattati da Google anche negli Stati Uniti: Google LLC è certificata secondo il Data Privacy Framework Svizzera-USA e UE-USA, che la Svizzera e l\'Unione europea riconoscono come protezione adeguata.</p>',
        '<p>Ultimo aggiornamento: [Da completare: data di pubblicazione dell\'informativa]</p>'
            => '<p>Ultimo aggiornamento: dicembre 2026</p>',
        '<p>Per qualsiasi domanda sui tuoi dati scrivi a questo indirizzo. [Da completare: se la palestra nomina un consulente per la protezione dei dati o un rappresentante nell\'UE, indicarne qui i contatti; altrimenti togliere questa frase]</p>'
            => '<p>Per qualsiasi domanda sui tuoi dati scrivi a questo indirizzo.</p>',
        'e con il tuo consenso. [Da completare: come la palestra raccoglie questo consenso, per esempio nel modulo d\'iscrizione]</p>'
            => 'e con il tuo consenso, che ci dai a voce quando ci parli del problema.</p>',
        'usiamo i tuoi dati solo per risponderti. [Da completare: per quanto tempo la palestra tiene le email e i messaggi ricevuti nella sua casella e sui social]</p>'
            => 'usiamo i tuoi dati solo per risponderti. Le email e i messaggi che riceviamo nella casella della palestra e sui social li teniamo per un anno e poi li cancelliamo; se vuoi che li cancelliamo prima, chiedilo e lo facciamo.</p>',
        'Li cancelliamo quando lo chiedi oppure [Da completare: dopo quanto tempo dalla fine dell\'abbonamento].</li>'
            => 'Li cancelliamo quando lo chiedi; altrimenti li cancelliamo noi, a mano, un anno dopo la fine dell\'abbonamento.</li>',
    ];

    /**
     * Testo dell'informativa. Pubblico perché lo usa anche la migrazione che aggiorna la versione
     * precedente, se nessuno l'ha ancora modificata dal pannello.
     */
    public static function privacyText(): string
    {
        $email = '<a href="mailto:'.self::EMAIL.'">'.self::EMAIL.'</a>';
        $phone = '<a href="tel:+41782154588">'.self::PHONE.'</a>';

        $text = <<<HTML
            <p>Questa pagina spiega quali dati personali raccoglie il sito di Universe Calisthenics, perché, chi li vede, per quanto tempo li teniamo e quali sono i tuoi diritti. Vale per chi visita il sito e per i clienti che usano l'area clienti.</p>
            <h3>Chi è responsabile dei dati</h3>
            <p>Universe Calisthenics Sagl, iscritta nel registro di commercio del Cantone Ticino con il numero IDI CHE-410.565.116, sede legale in Via al Fiume 4, 6962 Viganello. La palestra è in Via Carzo 20, 6900 Paradiso. Email {$email}, telefono {$phone}.</p>
            <p>Per qualsiasi domanda sui tuoi dati scrivi a questo indirizzo.</p>
            <h3>Quali leggi si applicano</h3>
            <p>La palestra ha sede in Svizzera: trattiamo i dati secondo la legge federale sulla protezione dei dati (LPD), in vigore nella versione attuale dal 1° settembre 2023, e la relativa ordinanza (OPDa). Se abiti nell'Unione europea e il regolamento generale sulla protezione dei dati (GDPR) si applica al trattamento, valgono anche i diritti che ti dà il GDPR.</p>
            <h3>Quando visiti il sito</h3>
            <p>Il server registra l'indirizzo IP, la data e l'ora, la pagina richiesta e il tipo di browser. Questi dati servono solo a far funzionare il sito e a proteggerlo da abusi, e non li usiamo per capire chi sei. Questi registri li tiene il nostro fornitore di hosting, Hostpoint, che di regola li conserva al massimo sei mesi e poi li cancella da solo.</p>
            <p>Il sito in sé non dà cookie a chi lo visita, a parte quelli di Google Analytics descritti qui sotto. Solo chi apre la pagina di accesso, l'area clienti o il pannello riceve un cookie tecnico che tiene aperta la sessione e protegge i moduli. Dopo l'accesso, un secondo cookie tecnico riconosce per 6 mesi il browser già usato: così chi prova password sbagliate sul tuo account non blocca anche te. Questi cookie sono indispensabili e non servono a seguirti. Non usiamo cookie di pubblicità, mappe o video incorporati; i caratteri tipografici arrivano dal nostro server e non da servizi esterni.</p><h3>Statistiche delle visite (Google Analytics)</h3><p>Per sapere quante persone visitano il sito e quali pagine leggono usiamo Google Analytics, un servizio di Google Ireland Limited. Google salva nel browser dei cookie (_ga, fino a 2 anni) e riceve dati sulla visita, come le pagine viste, il tipo di browser e di dispositivo e la zona approssimativa; i dati possono arrivare anche a Google LLC negli Stati Uniti. Noi vediamo solo numeri riassunti, non chi sei. Puoi bloccare questi cookie dalle impostazioni del browser o con il <a href="https://tools.google.com/dlpage/gaoptout?hl=it">componente di disattivazione di Google Analytics</a>. Come Google tratta i dati: <a href="https://policies.google.com/privacy?hl=it">informativa privacy di Google</a> e <a href="https://policies.google.com/technologies/partner-sites?hl=it">come Google usa i dati dei siti che usano i suoi servizi</a>.</p>
            <h3>Area clienti</h3>
            <p>Il sito non ha una registrazione aperta a tutti: se sei cliente, è la palestra a creare il tuo account con nome, cognome ed email. Al primo accesso scegli una password tua; la salviamo solo in forma cifrata (hash), quindi nessuno, nemmeno la palestra, può leggerla.</p>
            <p>Nell'area clienti trovi le schede di allenamento che il tuo allenatore prepara per te, con gli eventuali allegati in PDF, e puoi scaricarle in PDF. Una scheda può contenere indicazioni legate alla salute, per esempio un infortunio di cui tenere conto: sono dati particolarmente protetti, e li scriviamo solo se servono all'allenamento e con il tuo consenso, che ci dai a voce quando ci parli del problema.</p>
            <p>Nell'area clienti vedi anche il tuo abbonamento: il piano, fino a quando vale o quante entrate ti restano. Per questo registriamo il giorno di ogni entrata che usi.</p>
            <p>Per proteggere l'account registriamo data, ora e indirizzo IP degli accessi, dei tentativi falliti e delle modifiche fatte dagli amministratori. Se chiedi un link per reimpostare la password, ti mandiamo un'email all'indirizzo del tuo account. Per l'area clienti non raccogliamo altri dati: niente telefono, data di nascita, indirizzo o dati di pagamento.</p>
            <h3>Se ci contatti</h3>
            <p>Se ci scrivi con il modulo «Scrivici» del sito, riceviamo il tuo nome, la tua email e il messaggio, più il telefono e l'oggetto se li indichi, e l'argomento che scegli. Li usiamo solo per risponderti. Il messaggio resta nel pannello del sito, dove lo vedono solo gli amministratori della palestra, e arriva anche alla casella email della palestra. Nel pannello si cancella da solo dopo 12 mesi.</p><p>Il modulo non usa cookie e il sito non salva il tuo indirizzo IP con il messaggio. Contro lo spam conta, per al massimo un giorno, quanti messaggi arrivano dalla stessa connessione, usando un'impronta cifrata dell'indirizzo IP.</p><p>Se ci scrivi un'email, ci telefoni o ci scrivi sui social, usiamo i tuoi dati solo per risponderti. Le email e i messaggi che riceviamo nella casella della palestra e sui social li teniamo per un anno e poi li cancelliamo; se vuoi che li cancelliamo prima, chiedilo e lo facciamo.</p>
            <h3>Perché li trattiamo</h3>
            <ul>
            <li>Per darti il servizio per cui ti sei iscritto: l'accesso all'area clienti, il tuo abbonamento e le tue schede (esecuzione del contratto con la palestra).</li>
            <li>Per risponderti quando ci scrivi, anche con il modulo di contatto (interesse legittimo a rispondere a chi ci contatta e, se vuoi iscriverti, preparazione del contratto).</li><li>Per la sicurezza del sito e degli account: registri degli accessi, cookie tecnici, blocco dei tentativi ripetuti (interesse legittimo a proteggere i dati di tutti).</li>
            <li>Per le statistiche delle visite con Google Analytics: interesse legittimo a capire quali pagine servono a chi visita il sito e a migliorarlo. Puoi opporti bloccando i cookie come spiegato sopra.</li><li>Per le indicazioni sulla salute nelle schede: il tuo consenso, che puoi revocare in ogni momento.</li>
            </ul>
            <p>Non usiamo i dati per pubblicità, non creiamo profili e non prendiamo decisioni automatiche su di te.</p>
            <h3>Chi li vede</h3>
            <p>I tuoi dati li vedono solo tu e gli amministratori della palestra, cioè le persone che gestiscono il sito e preparano le schede. Per far funzionare il sito ci affidiamo a pochi fornitori, che trattano i dati solo per nostro conto e secondo le nostre istruzioni:</p>
            <ul>
            <li>hosting del sito e dei backup: Hostpoint AG, Rapperswil-Jona, con server in Svizzera.</li>
            <li>invio delle email per la password e degli avvisi dei messaggi del modulo di contatto: il server di posta di Hostpoint, in Svizzera.</li><li>casella email della palestra, dove arrivano le tue email e gli avvisi dei messaggi del modulo di contatto: Gmail, un servizio di Google.</li>
            <li>statistiche delle visite: Google Analytics (Google Ireland Limited, con possibile trasferimento a Google LLC negli Stati Uniti).</li><li>controllo delle password rubate: quando scegli una nuova password, il sito chiede al servizio Have I Been Pwned se compare tra le password finite in rete. Invia solo i primi 5 caratteri di un codice ricavato dalla password, mai la password né la tua email.</li>
            </ul>
            <p>Non vendiamo e non cediamo i dati ad altri. Li comunichiamo alle autorità solo se la legge ci obbliga.</p>
            <p>Il sito, i backup e l'invio delle email restano in Svizzera. I dati di Google Analytics e le email che arrivano nella casella Gmail della palestra possono essere trattati da Google anche negli Stati Uniti: Google LLC è certificata secondo il Data Privacy Framework Svizzera-USA e UE-USA, che la Svizzera e l'Unione europea riconoscono come protezione adeguata.</p>
            <h3>Come li proteggiamo</h3>
            <p>Il sito funziona solo con connessione cifrata (HTTPS). Le password sono salvate in forma cifrata, gli amministratori accedono con la verifica in due passaggi, ogni cliente vede solo le proprie schede e i backup sono cifrati. Se dovesse succedere una violazione dei dati che ti mette a rischio, avvisiamo l'autorità e, se serve, anche te.</p>
            <h3>Per quanto tempo li teniamo</h3>
            <ul>
            <li>Account, abbonamenti con le entrate, schede e allegati: finché sei cliente. Li cancelliamo quando lo chiedi; altrimenti li cancelliamo noi, a mano, un anno dopo la fine dell'abbonamento.</li>
            <li>Registro degli accessi e delle modifiche: 12 mesi. Se il tuo account viene cancellato, nel registro non restano né il tuo nome né i tuoi indirizzi IP.</li>
            <li>Sessione: fino all'uscita, o dopo 2 ore senza attività. Cookie del browser riconosciuto: 6 mesi. Link per reimpostare la password: 30 minuti.</li>
            <li>Messaggi scritti con il modulo di contatto: 12 mesi nel pannello, poi si cancellano da soli.</li><li>Registri degli errori del sito: 30 giorni.</li>
            <li>Copie di sicurezza (backup): si cancellano da sole dopo circa 6 mesi, e fino ad allora possono contenere anche i dati di un account già cancellato.</li>
            </ul>
            <h3>I tuoi diritti</h3>
            <p>Puoi chiedere in ogni momento:</p>
            <ul>
            <li>quali dati abbiamo su di te e a cosa servono;</li>
            <li>di correggere i dati sbagliati;</li>
            <li>di cancellare i tuoi dati, o di non trattarli più per un certo scopo;</li>
            <li>di ricevere i tuoi dati in un formato leggibile da un computer;</li>
            <li>di revocare un consenso che ci hai dato, senza che questo tocchi quanto fatto prima.</li>
            </ul>
            <p>Dall'area clienti puoi scaricare da solo, in ogni momento, i tuoi dati, il tuo abbonamento e le tue schede con la voce «Scarica i miei dati». Per tutto il resto scrivi a {$email}: ti rispondiamo entro 30 giorni. Potremmo chiederti di dimostrare che sei proprio tu, per non dare i tuoi dati a qualcun altro.</p>
            <p>Se pensi che trattiamo i tuoi dati in modo scorretto puoi rivolgerti all'Incaricato federale della protezione dei dati e della trasparenza (IFPDT, <a href="https://www.edoeb.admin.ch">www.edoeb.admin.ch</a>). Se abiti nell'Unione europea puoi rivolgerti anche all'autorità di protezione dei dati del tuo paese.</p>
            <h3>Modifiche a questa informativa</h3>
            <p>Se cambiamo il modo in cui trattiamo i dati aggiorniamo questa pagina. Fa fede la versione pubblicata qui.</p>
            <p>Ultimo aggiornamento: dicembre 2026</p>
            HTML;

        return preg_replace('/>\s+</', '><', trim($text));
    }

    private function aboutPage(): array
    {
        $text = <<<'HTML'
            <h3>L'inizio della passione</h3>
            <p>Sono nel mondo del Calisthenics da 10 anni e inizialmente era una passione che condividevo con alcuni miei amici andandoci ad allenare al parchetto praticamente ogni giorno. Con il passare del tempo la passione è diventata amore anche dopo aver partecipato a molti raduni ed eventi in giro per l'Italia.</p>
            <p>Oltre a diventare un atleta, gareggiando a gare di endurance a livello nazionale e internazionali con buoni piazzamenti, ho iniziato la carriera da allenatore. Il mio risultato maggiore è quello di aver fatto conoscere e diffuso questa bellissima disciplina. In 3 anni ho allenato più di 100 persone e ho creato vari eventi sportivi tra cui gare a livello nazionale.</p>
            <h3>La prima società in Ticino</h3>
            <p>Ho iniziato a fare corpo libero all'età di 19 anni. Inizialmente l'ho visto come un modo per trasformare il mio fisico. Mi allenavo al percorso vita oppure alle sbarre dei parchi giochi. Dopo poco tempo abbiamo iniziato ad allenarci in gruppo per darci motivazione e vedendo ottimi risultati, infatti dopo poco tempo abbiamo deciso di creare la prima società sportiva in Ticino di Calisthenics.</p>
            <p>Ho iniziato a partecipare a gare a livello nazionale e internazionale. 6 anni fa ho partecipato al mio primo campionato svizzero, fino al 2022 nel quale mi sono classificato al 3° posto. Oltre ai bellissimi risultati atletici ho deciso di mettermi in gioco e fare dei corsi appositi tra cui un corso in Italia per diventare istruttore. Oltre che una passione per me è diventato uno stile di vita.</p>
            HTML;

        return $this->page('Chi siamo', 'La storia di Universe Calisthenics, la prima società sportiva di calisthenics in Ticino.', true, 40, [
            $this->section('testo', [
                'titolo' => 'La storia',
                'testo' => preg_replace('/>\s+</', '><', trim($text)),
            ]),
            $this->section('allenatori', ['titolo' => 'Allenatori']),
        ]);
    }

    private function page(string $title, string $description, bool $inMenu, int $order, array $sections): array
    {
        return [
            'meta' => ['titolo' => $title, 'descrizione' => $description, 'nel_menu' => $inMenu, 'ordine_menu' => $order],
            'sections' => $sections,
        ];
    }

    private function section(string $type, array $data): array
    {
        return ['id' => PageEditor::newId(), 'type' => $type, 'data' => $data];
    }

    private function phone(): string
    {
        return '<a href="tel:+41782154588">'.self::PHONE.'</a>';
    }
}
