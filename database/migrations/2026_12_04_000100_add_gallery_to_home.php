<?php

use App\Content\PageEditor;
use App\Models\ContentEntry;
use Database\Seeders\ContentSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Per i siti già installati: aggiunge alla home una sezione «Galleria di foto» vuota, prima di
| «Dove siamo» (o in fondo se la home non la ha), nella versione pubblicata e nell'eventuale bozza,
| se la home non ha già una galleria. Senza foto la sezione non compare sul sito: basta sceglierle
| dal pannello e pubblicare. Le versioni precedenti restano tra le versioni delle pagine.
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $entry = ContentEntry::where('key', ContentEntry::pageKey('home'))->first();
            if ($entry === null) {
                return;
            }

            $sectionId = PageEditor::newId();

            $withGallery = function (?array $page) use ($sectionId): ?array {
                if (! is_array($page)) {
                    return $page;
                }

                $sections = array_values((array) ($page['sections'] ?? []));
                $position = count($sections);

                foreach ($sections as $index => $section) {
                    if (($section['type'] ?? null) === 'galleria') {
                        return $page;
                    }
                    if (($section['type'] ?? null) === 'contatti' && $position === count($sections)) {
                        $position = $index;
                    }
                }

                array_splice($sections, $position, 0, [[
                    'id' => $sectionId,
                    'type' => 'galleria',
                    'data' => ContentSeeder::homeGallerySection(),
                ]]);
                $page['sections'] = $sections;

                return $page;
            };

            $published = $withGallery($entry->published);
            $draft = $withGallery($entry->draft);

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
        // La sezione si toglie dal pannello.
    }
};
