<?php

use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| La palestra ha chiesto di togliere dappertutto i segni «da verificare» (dicembre 2026): toglie le spunte
| «Da verificare» di abbonamenti, orari dei corsi e orari di apertura, e i segnaposto tra parentesi quadre
| come «[da verificare]» o «[Da completare: …]» da tutti i contenuti, pubblicati e in bozza. Il resto del
| testo resta com'è; un campo che conteneva solo il segnaposto resta vuoto. Gira dopo la migrazione che
| completa l'informativa, così lì i dati trovati prendono il posto dei segnaposto. La versione precedente
| di un contenuto pubblicato resta tra le versioni. L'informativa che quella migrazione non ha potuto
| completare (testo già riscritto dal pannello) resta com'è: togliendo solo i segnaposto resterebbero frasi
| monche come «Ultimo aggiornamento:»; va completata a mano.
*/
return new class extends Migration
{
    private const FLAGS = ['da_verificare', 'orari_da_verificare'];

    public function up(): void
    {
        ContentEntry::query()->orderBy('id')->each(function (ContentEntry $entry) {
            if ($entry->key === ContentEntry::pageKey('privacy') && $this->privacyStillIncomplete($entry)) {
                return;
            }

            $published = is_array($entry->published) ? $this->clean($entry->published) : null;
            $draft = is_array($entry->draft) ? $this->clean($entry->draft) : null;
            $publishedChanged = $published !== null && $published !== $entry->published;
            $draftChanged = $draft !== null && $draft !== $entry->draft;

            if (! $publishedChanged && ! $draftChanged) {
                return;
            }

            DB::transaction(function () use ($entry, $published, $draft, $publishedChanged, $draftChanged) {
                if ($draftChanged) {
                    $entry->forceFill(['draft' => $draft]);
                }
                if ($publishedChanged) {
                    $entry->forceFill(['published' => $published, 'published_at' => now(), 'published_by' => null]);
                }
                $entry->save();
                if ($publishedChanged) {
                    $entry->revisions()->create(['data' => $published, 'published_at' => now()]);
                }
            });
        });
    }

    public function down(): void
    {
        // I contenuti di prima si ripristinano dal pannello, tra le versioni.
    }

    private function privacyStillIncomplete(ContentEntry $entry): bool
    {
        $texts = [];
        $data = [$entry->published, $entry->draft];
        array_walk_recursive($data, function ($value) use (&$texts) {
            if (is_string($value)) {
                $texts[] = $value;
            }
        });
        $text = implode("\n", $texts);

        foreach (array_keys(ContentSeeder::PRIVACY_COMPLETION_CHANGES) as $before) {
            preg_match_all('/\[Da completare: [^\]]*\]/u', $before, $marks);
            foreach ($marks[0] as $mark) {
                if (str_contains($text, $mark)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function clean(array $data): array
    {
        $isList = array_is_list($data);
        $out = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && in_array($key, self::FLAGS, true) && $value) {
                $value = false;
            } elseif (is_array($value)) {
                $value = $this->clean($value);
            } elseif (is_string($value)) {
                $cleaned = $this->strip($value);
                if ($cleaned !== $value && $cleaned === '') {
                    // In un elenco (per esempio «cosa comprende») la riga sparisce; un campo resta vuoto.
                    if ($isList) {
                        continue;
                    }
                    $cleaned = null;
                }
                $value = $cleaned;
            }
            $out[$key] = $value;
        }

        return $isList ? array_values($out) : $out;
    }

    private function strip(string $text): string
    {
        if (! preg_match('/\[(?:da|Da|DA) (?:verificare|completare)\b/u', $text)) {
            return $text;
        }

        $mark = '\[(?:da|Da|DA) (?:verificare|completare)\b[^\]]*\]';
        // Paragrafi o voci di elenco fatti solo del segnaposto.
        $text = preg_replace('#<(p|li)>\s*'.$mark.'\s*</\1>#u', '', $text);
        // Segnaposto in mezzo al testo, con lo spazio o l'a capo che lo precede.
        $text = preg_replace('/[ \t]*\R?[ \t]*'.$mark.'/u', '', $text);

        return trim($text);
    }
};
