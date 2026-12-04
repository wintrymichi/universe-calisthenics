<?php

namespace App\Services\Media;

use App\Models\ContentEntry;
use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * Dove è usata una foto: serve a non eliminare immagini ancora presenti nel sito o in una bozza.
 */
class MediaUsage
{
    /**
     * @return Collection<int, ContentEntry>
     */
    public function entriesUsing(Media $media): Collection
    {
        // Gli ID sono solo lettere minuscole e cifre: nessun carattere speciale per LIKE.
        $pattern = '%"'.$media->getKey().'"%';

        return ContentEntry::query()
            ->where(fn ($query) => $query->where('draft', 'like', $pattern)->orWhere('published', 'like', $pattern))
            ->get();
    }

    /**
     * Contenuti che usano almeno una foto (nella bozza o nella versione pubblicata).
     *
     * @return Collection<int, ContentEntry>
     */
    public function entriesUsingAny(): Collection
    {
        $ids = Media::query()->pluck('id')->all();

        return ContentEntry::query()->get()
            ->filter(fn (ContentEntry $entry) => $this->contains($entry->draft, $ids) || $this->contains($entry->published, $ids))
            ->values();
    }

    /**
     * Toglie le foto indicate da bozze e versioni pubblicate: un campo foto diventa vuoto,
     * negli elenchi di foto la voce sparisce.
     *
     * @param  array<int, string>  $ids
     */
    public function removeFromContent(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        foreach (ContentEntry::query()->get() as $entry) {
            $draft = $this->strip($entry->draft, $ids);
            $published = $this->strip($entry->published, $ids);

            if ($draft !== $entry->draft || $published !== $entry->published) {
                $entry->forceFill(['draft' => $draft, 'published' => $published])->save();
            }
        }
    }

    private function contains(mixed $value, array $ids): bool
    {
        if (is_string($value)) {
            return in_array($value, $ids, true);
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->contains($item, $ids)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function strip(mixed $value, array $ids): mixed
    {
        if (is_string($value)) {
            return in_array($value, $ids, true) ? null : $value;
        }

        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            $out = [];
            foreach ($value as $item) {
                if (is_string($item) && in_array($item, $ids, true)) {
                    continue;
                }
                $out[] = $this->strip($item, $ids);
            }

            return $out;
        }

        return array_map(fn ($item) => $this->strip($item, $ids), $value);
    }
}
