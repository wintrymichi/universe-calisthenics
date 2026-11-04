<?php

use App\Content\PageEditor;
use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Per i siti già installati (il seeder non tocca i contenuti che esistono già):
| 1. aggiunge in fondo alla pagina Contatti la sezione «Modulo per scriverci», nella versione
|    pubblicata e nell'eventuale bozza, se la pagina non ha già un modulo;
| 2. aggiorna l'informativa sulla privacy con il modulo di contatto, solo se i paragrafi da cambiare
|    sono ancora quelli iniziali e la pagina non ha una bozza: un testo corretto dal pannello resta com'è.
| Le versioni precedenti restano tra le versioni delle pagine.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $this->addFormToContactPage();
            $this->updatePrivacyPage();
        });
    }

    private function addFormToContactPage(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('contatti'))->first();
        if ($entry === null) {
            return;
        }

        $withForm = function (?array $page): ?array {
            if (! is_array($page)) {
                return $page;
            }

            foreach ((array) ($page['sections'] ?? []) as $section) {
                if (($section['type'] ?? null) === 'modulo') {
                    return $page;
                }
            }

            $page['sections'] = [
                ...array_values((array) ($page['sections'] ?? [])),
                ['id' => PageEditor::newId(), 'type' => 'modulo', 'data' => ContentSeeder::contactFormSection()],
            ];

            return $page;
        };

        $published = $withForm($entry->published);
        $draft = $withForm($entry->draft);

        if ($published !== $entry->published) {
            $entry->forceFill(['published' => $published, 'published_at' => now(), 'published_by' => null]);
            $entry->revisions()->create(['data' => $published, 'published_at' => now()]);
        }

        if ($draft !== $entry->draft) {
            $entry->forceFill(['draft' => $draft]);
        }

        $entry->save();
    }

    private function updatePrivacyPage(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->first();
        $sections = $entry?->published['sections'] ?? [];

        if ($entry === null || $entry->hasDraft() || count($sections) !== 1 || ($sections[0]['type'] ?? null) !== 'testo') {
            return;
        }

        $text = (string) ($sections[0]['data']['testo'] ?? '');
        foreach (ContentSeeder::PRIVACY_CONTACT_FORM_CHANGES as $before => $after) {
            if (substr_count($text, $before) !== 1) {
                return;
            }
            $text = str_replace($before, $after, $text);
        }

        $data = $entry->published;
        $data['sections'][0]['data']['testo'] = $text;

        $entry->forceFill(['published' => $data, 'published_at' => now(), 'published_by' => null])->save();
        $entry->revisions()->create(['data' => $data, 'published_at' => now()]);
    }

    public function down(): void
    {
        // Il modulo si toglie dal pannello e i testi precedenti si ripristinano tra le versioni delle pagine.
    }
};
