<?php

use App\Content\Documents;
use App\Models\ContentEntry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Per il sito già installato: scrive l'ID di Google Analytics della palestra nelle impostazioni
| ("Contatti e impostazioni"), nella versione pubblicata e nell'eventuale bozza, solo dove il campo
| non c'è ancora. Da lì si cambia o si svuota per spegnere le statistiche. Sulle installazioni
| nuove (impostazioni create dopo, dal seeder) il campo resta vuoto.
*/
return new class extends Migration
{
    private const ID = 'G-NE6YR40F6M';

    public function up(): void
    {
        DB::transaction(function () {
            $entry = ContentEntry::where('key', Documents::SETTINGS)->first();
            if ($entry === null) {
                return;
            }

            $withId = fn (?array $settings): ?array => is_array($settings) && ! array_key_exists('google_analytics', $settings)
                ? [...$settings, 'google_analytics' => self::ID]
                : $settings;

            $published = $withId($entry->published);
            $draft = $withId($entry->draft);

            if ($published !== $entry->published) {
                $entry->forceFill(['published' => $published, 'published_at' => now(), 'published_by' => null]);
                $entry->revisions()->create(['data' => $published, 'published_at' => now()]);
            }

            if ($draft !== $entry->draft) {
                $entry->forceFill(['draft' => $draft]);
            }

            $entry->save();
        });
    }

    public function down(): void
    {
        // L'ID si cambia o si toglie dal pannello.
    }
};
