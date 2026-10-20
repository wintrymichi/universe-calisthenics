<?php

namespace App\Content;

use App\Models\ContentEntry;
use Illuminate\Support\Str;

/**
 * Lettura e modifica della struttura di una pagina: {meta: {...}, sections: [{id, type, data}]}.
 */
class PageEditor
{
    public const MAX_SECTIONS = 30;

    public function entry(string $slug): ContentEntry
    {
        return ContentEntry::where('key', ContentEntry::pageKey($slug))
            ->where('type', ContentEntry::TYPE_PAGE)
            ->firstOrFail();
    }

    /**
     * @return array{meta: array<string, mixed>, sections: array<int, array{id: string, type: string, data: array<string, mixed>}>}
     */
    public function working(ContentEntry $entry): array
    {
        $data = $entry->working();

        return [
            'meta' => (array) ($data['meta'] ?? []),
            'sections' => array_values(array_filter(
                (array) ($data['sections'] ?? []),
                fn ($section) => is_array($section) && isset($section['id'], $section['type']),
            )),
        ];
    }

    public function sectionIndex(array $data, string $id): int
    {
        foreach ($data['sections'] as $index => $section) {
            if ($section['id'] === $id) {
                return $index;
            }
        }

        abort(404);
    }

    public static function newId(string $prefix = 's'): string
    {
        return $prefix.Str::lower(Str::random(10));
    }

    /**
     * Sposta un elemento di una lista di una posizione in su o in giù.
     */
    public static function move(array $list, int $index, string $direction): array
    {
        $target = $direction === 'up' ? $index - 1 : $index + 1;

        if ($target < 0 || $target >= count($list)) {
            return $list;
        }

        [$list[$index], $list[$target]] = [$list[$target], $list[$index]];

        return array_values($list);
    }
}
