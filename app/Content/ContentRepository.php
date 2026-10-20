<?php

namespace App\Content;

use App\Models\ContentEntry;
use App\Models\Media;
use Illuminate\Support\Collection;

/**
 * Legge i contenuti per il sito pubblico. I visitatori vedono solo la versione pubblicata;
 * un amministratore con l'anteprima attiva vede le bozze.
 */
class ContentRepository
{
    /** @var array<string, ContentEntry|null> */
    private array $entries = [];

    /** @var Collection<string, Media>|null */
    private ?Collection $mediaCache = null;

    private ?bool $previewing = null;

    public function previewing(): bool
    {
        return $this->previewing ??= (bool) (request()->user()?->isAdmin()
            && request()->hasSession()
            && request()->session()->get('content_preview'));
    }

    public function entry(string $key): ?ContentEntry
    {
        if (! array_key_exists($key, $this->entries)) {
            $this->entries[$key] = ContentEntry::where('key', $key)->first();
        }

        return $this->entries[$key];
    }

    public function get(string $key): ?array
    {
        $entry = $this->entry($key);

        if (! $entry) {
            return null;
        }

        return $this->previewing() ? ($entry->draft ?? $entry->published) : $entry->published;
    }

    public function page(string $slug): ?array
    {
        return $this->get(ContentEntry::pageKey($slug));
    }

    /**
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        return $this->get(Documents::SETTINGS) ?? [];
    }

    /**
     * Abbonamenti visibili, eventualmente di un solo gruppo.
     *
     * @return array<int, array<string, mixed>>
     */
    public function plans(string $group = 'tutti'): array
    {
        return array_values(array_filter(
            $this->get(Documents::PLANS)['items'] ?? [],
            fn (array $plan) => ($plan['visibile'] ?? true) && ($group === 'tutti' || ($plan['gruppo'] ?? null) === $group),
        ));
    }

    public function plansToVerify(): bool
    {
        foreach ($this->plans() as $plan) {
            if ($plan['da_verificare'] ?? false) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, nota: ?string, da_verificare: bool}
     */
    public function schedule(): array
    {
        $doc = $this->get(Documents::SCHEDULE) ?? [];
        $items = $doc['items'] ?? [];

        usort($items, fn (array $a, array $b) => [(int) ($a['giorno'] ?? 9), $a['inizio'] ?? ''] <=> [(int) ($b['giorno'] ?? 9), $b['inizio'] ?? '']);

        return [
            'items' => $items,
            'nota' => $doc['nota'] ?? null,
            'da_verificare' => (bool) ($doc['da_verificare'] ?? false),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function trainers(): array
    {
        return $this->get(Documents::TRAINERS)['items'] ?? [];
    }

    /**
     * Le pagine da mostrare nel menu, nell'ordine scelto.
     *
     * @return array<int, array{title: string, url: string, slug: string}>
     */
    public function menu(): array
    {
        $items = [];

        foreach (ContentEntry::where('type', ContentEntry::TYPE_PAGE)->get() as $entry) {
            $this->entries[$entry->key] ??= $entry;
            $data = $this->previewing() ? ($entry->draft ?? $entry->published) : $entry->published;
            $slug = $entry->slug();

            if (! $data || $slug === 'home' || ! ($data['meta']['nel_menu'] ?? false)) {
                continue;
            }

            $items[] = [
                'title' => (string) ($data['meta']['titolo'] ?? $slug),
                'url' => url('/'.$slug),
                'slug' => $slug,
                'order' => (int) ($data['meta']['ordine_menu'] ?? 50),
            ];
        }

        usort($items, fn ($a, $b) => [$a['order'], $a['title']] <=> [$b['order'], $b['title']]);

        return array_map(fn ($item) => array_diff_key($item, ['order' => true]), $items);
    }

    /**
     * Pagine pubblicate, per la sitemap.
     *
     * @return array<int, string>
     */
    public function publishedSlugs(): array
    {
        return ContentEntry::where('type', ContentEntry::TYPE_PAGE)
            ->whereNotNull('published')
            ->pluck('key')
            ->map(fn (string $key) => substr($key, 5))
            ->values()
            ->all();
    }

    public function media(?string $id): ?Media
    {
        if (! $id) {
            return null;
        }

        $this->mediaCache ??= Media::all()->keyBy('id');

        return $this->mediaCache->get($id);
    }
}
