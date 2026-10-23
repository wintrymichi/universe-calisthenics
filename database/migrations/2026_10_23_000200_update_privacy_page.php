<?php

use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Aggiorna l'informativa sulla privacy dei siti già installati: il seeder non tocca i contenuti che
| esistono già. Si cambia solo se la pagina è ancora quella iniziale, senza modifiche né bozze: un testo
| già corretto dal pannello resta com'è. La versione precedente resta tra le versioni della pagina.
*/
return new class extends Migration
{
    private const PREVIOUS_TEXT = <<<'HTML'
        <h3>Chi è responsabile dei dati</h3>
        <p>Universe Calisthenics, Via Carzo 20, 6900 Paradiso, <a href="mailto:universecalisthenics@gmail.com">universecalisthenics@gmail.com</a>, telefono <a href="tel:+41782154588">078 215 45 88</a>. [Da completare: nome della persona o della società titolare del trattamento]</p>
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
        <p>Puoi chiedere quali dati abbiamo su di te, correggerli o farli cancellare. Dall'area clienti puoi scaricare in ogni momento i tuoi dati e le tue schede, con la voce «Scarica i miei dati». Per il resto scrivi a <a href="mailto:universecalisthenics@gmail.com">universecalisthenics@gmail.com</a>. Se pensi che i tuoi dati siano trattati in modo scorretto puoi rivolgerti all'Incaricato federale della protezione dei dati e della trasparenza (IFPDT).</p>
        <p>Ultimo aggiornamento: [Da completare: data di pubblicazione dell'informativa]</p>
        HTML;

    public function up(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->first();
        $sections = $entry?->published['sections'] ?? [];

        if ($entry === null || $entry->hasDraft() || count($sections) !== 1
            || ($sections[0]['type'] ?? null) !== 'testo'
            || ($sections[0]['data']['testo'] ?? null) !== preg_replace('/>\s+</', '><', self::PREVIOUS_TEXT)) {
            return;
        }

        $data = $entry->published;
        $data['sections'][0]['data']['testo'] = ContentSeeder::privacyText();

        DB::transaction(function () use ($entry, $data) {
            $entry->forceFill(['published' => $data, 'published_at' => now(), 'published_by' => null])->save();
            $entry->revisions()->create(['data' => $data, 'published_at' => now()]);
        });
    }

    public function down(): void
    {
        // Il testo precedente si ripristina dal pannello, tra le versioni della pagina.
    }
};
