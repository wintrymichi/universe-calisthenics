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
}
