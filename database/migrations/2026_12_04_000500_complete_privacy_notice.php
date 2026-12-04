<?php

use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Informativa dei siti già installati: completa i dati da verificare che si sono trovati (titolare, hosting,
| email, garanzia per gli Stati Uniti, data). Si cambia solo se ogni frase da sostituire c'è ancora, una
| volta sola, e la pagina non ha una bozza: un testo già riscritto dal pannello resta com'è e va
| aggiornato a mano (vedi docs/pannello.md). La versione precedente resta tra le versioni della pagina.
*/
return new class extends Migration
{
    public function up(): void
    {
        $entry = ContentEntry::where('key', ContentEntry::pageKey('privacy'))->first();
        $sections = $entry?->published['sections'] ?? [];

        if ($entry === null || $entry->hasDraft() || count($sections) !== 1 || ($sections[0]['type'] ?? null) !== 'testo') {
            return;
        }

        $text = (string) ($sections[0]['data']['testo'] ?? '');
        foreach (ContentSeeder::PRIVACY_COMPLETION_CHANGES as $before => $after) {
            if (substr_count($text, $before) !== 1) {
                return;
            }
            $text = str_replace($before, $after, $text);
        }

        $data = $entry->published;
        $data['sections'][0]['data']['testo'] = $text;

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
