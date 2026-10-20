<?php

namespace Database\Seeders;

use App\Content\Documents;
use App\Content\PageEditor;
use App\Models\ContentEntry;
use Illuminate\Database\Seeder;

/**
 * Contenuti iniziali del sito, ripresi dal sito attuale (universecalisthenics.ch, ottobre 2026).
 * Prezzi, orari e "cosa comprende" sono segnati "da verificare"; dove un dato non esiste
 * c'è un segnaposto tra parentesi quadre, evidenziato sul sito finché qualcuno non lo completa.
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
            // Copiati dal vecchio sito, ma le lezioni del martedì e del venerdì iniziano alle 6:30.
            'orari_da_verificare' => true,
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
        $other = ['[Da completare: cosa comprende]'];
        $conditions = '[Da completare: rinnovo, sospensione, disdetta e validità]';
        $validity = '[Da completare: validità del pacchetto e condizioni]';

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
            $this->plan('Scheda personalizzata', 'extra', '[Da verificare: sul vecchio sito la durata era «1»]', 'Scheda di allenamento personalizzata.', [[null, 60]], $other, '[Da completare: come si richiede e ogni quanto si aggiorna]'),
        ]];
    }

    /**
     * @param  array<int, array{0: ?string, 1: int, 2?: int, 3?: int, 4?: int}>  $prices  etichetta, prezzo, rate, importo rata, totale a rate
     */
    private function plan(string $name, string $group, ?string $duration, string $description, array $prices, array $includes, string $conditions): array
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
            'da_verificare' => true,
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
            'da_verificare' => true,
        ];
    }

    private function trainers(): array
    {
        return ['items' => [
            ['id' => PageEditor::newId('i'), 'nome' => 'Patrick', 'foto' => null, 'bio' => '[Da completare: due o tre righe su Patrick]'],
            ['id' => PageEditor::newId('i'), 'nome' => 'Stefano', 'foto' => null, 'bio' => '[Da completare: due o tre righe su Stefano]'],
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
                'invito' => 'La prova in palestra è gratuita [da verificare]. Per prenotarla chiama o scrivi al '.self::PHONE.'.',
            ]),
            $this->section('foto_testo', [
                'titolo' => 'La palestra',
                'testo' => '<p>Universe Calisthenics nasce dalla prima società sportiva di calisthenics in Ticino. I corsi sono per tutti i livelli, e c\'è un abbonamento per i bambini dai 6 ai 14 anni.</p><p>[Da completare: due righe su come si svolge una lezione]</p>',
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
                'testo' => "Prezzi in franchi svizzeri. Gli abbonamenti si possono pagare anche a rate.\n[Da completare: chi ha diritto al prezzo studenti e quale documento serve]",
                'gruppo' => 'tutti',
                'stile' => 'completo',
                'link_testo' => null,
                'link_url' => null,
            ]),
            $this->section('invito', [
                'titolo' => 'Prova gratuita [da verificare]',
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
                'testo' => "Lezioni di gruppo di calisthenics base, functional training e fat burning, al massimo 5 persone per lezione.\n[Da completare: come si prenota un posto e cosa portare]",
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
        ]);
    }

    private function privacyPage(): array
    {
        $email = '<a href="mailto:'.self::EMAIL.'">'.self::EMAIL.'</a>';

        $text = <<<HTML
            <h3>Chi è responsabile dei dati</h3>
            <p>Universe Calisthenics, Via Carzo 20, 6900 Paradiso, {$email}, telefono {$this->phone()}. [Da completare: nome della persona o della società titolare del trattamento]</p>
            <h3>Quando visiti il sito</h3>
            <p>Il server registra l'indirizzo IP, la data e l'ora, la pagina richiesta e il tipo di browser. Questi dati servono solo a far funzionare il sito e a proteggerlo da abusi. [Da completare: per quanti giorni l'hosting conserva questi registri]</p>
            <p>Chi visita il sito non riceve cookie. Solo chi apre la pagina di accesso, l'area clienti o il pannello riceve un cookie tecnico che tiene aperta la sessione e protegge i moduli. Dopo l'accesso, un secondo cookie tecnico riconosce per 6 mesi il browser già usato: così chi prova password sbagliate sul tuo account non blocca anche te. Non usiamo cookie di statistica o di pubblicità né strumenti di analisi; i caratteri tipografici arrivano dal nostro server e non da servizi esterni.</p>
            <h3>Area clienti</h3>
            <p>Se sei cliente, la palestra crea il tuo account con nome, cognome ed email. Nell'area clienti trovi le schede di allenamento preparate dal tuo allenatore, con gli eventuali allegati. Per proteggere l'account registriamo data, ora e indirizzo IP degli accessi. Attraverso il sito non raccogliamo altri dati.</p>
            <p>Questi dati servono a darti il servizio per cui ti sei iscritto. Li vedono solo tu e gli amministratori della palestra.</p>
            <h3>Per quanto tempo li teniamo</h3>
            <p>Account e schede restano finché sei cliente. Li cancelliamo quando lo chiedi oppure [Da completare: dopo quanto tempo dalla fine dell'abbonamento]. Il registro degli accessi si cancella dopo 12 mesi. Le copie di sicurezza (backup) si cancellano da sole dopo circa 6 mesi: fino ad allora possono contenere anche i dati di un account già cancellato.</p>
            <h3>A chi li affidiamo</h3>
            <p>Il sito è ospitato da [Da completare: fornitore di hosting e paese dei server]. Le email per reimpostare la password partono tramite [Da completare: servizio email]. Non vendiamo e non cediamo i dati ad altri.</p>
            <h3>I tuoi diritti</h3>
            <p>Puoi chiedere quali dati abbiamo su di te, correggerli o farli cancellare. Dall'area clienti puoi scaricare in ogni momento i tuoi dati e le tue schede, con la voce «Scarica i miei dati». Per il resto scrivi a {$email}. Se pensi che i tuoi dati siano trattati in modo scorretto puoi rivolgerti all'Incaricato federale della protezione dei dati e della trasparenza (IFPDT).</p>
            <p>Ultimo aggiornamento: [Da completare: data di pubblicazione dell'informativa]</p>
            HTML;

        return $this->page('Privacy', 'Come Universe Calisthenics tratta i dati di chi visita il sito e dei clienti dell\'area riservata.', false, 90, [
            $this->section('testo', [
                'titolo' => 'Informativa sulla privacy',
                'testo' => preg_replace('/>\s+</', '><', trim($text)),
            ]),
        ]);
    }

    private function aboutPage(): array
    {
        $text = <<<'HTML'
            <p>[Da verificare: il vecchio sito raccontava due storie in prima persona senza dire di chi sono, e alcuni numeri non coincidono (100 o più di 300 atleti allenati, terzo posto al campionato svizzero nel 2022 o nel 2024). Riscrivi il testo con nomi e dati giusti prima di pubblicare.]</p>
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
