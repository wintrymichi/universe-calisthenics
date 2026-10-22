<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\Documents;
use App\Content\FormSchema;
use App\Content\PageEditor;
use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Models\Media;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gli elenchi di dati del sito: abbonamenti e prezzi, orari dei corsi, allenatori.
 * Come per le pagine, si modifica una bozza che va pubblicata.
 */
class CollectionController extends Controller
{
    public const MAX_ITEMS = 100;

    public function __construct(private AuditLogger $audit) {}

    public function index(string $collection): View
    {
        $config = $this->config($collection);
        $entry = $this->entry($config);
        $data = $entry->working();
        $items = array_values((array) ($data['items'] ?? []));

        return view('admin.collections.index', [
            'slug' => $collection,
            'config' => $config,
            'entry' => $entry,
            'items' => $items,
            'summaries' => array_map(fn (array $item) => Documents::itemSummary($collection, $item), $items),
            'documentFields' => Documents::documentFields($collection),
            'document' => array_diff_key($data, ['items' => true]),
        ]);
    }

    public function updateDocument(Request $request, string $collection, FormSchema $schema): RedirectResponse
    {
        $config = $this->config($collection);
        $fields = Documents::documentFields($collection);
        abort_if($fields === [], 404);

        $entry = $this->entry($config);
        $data = $entry->working();
        $data = ['items' => $data['items'] ?? []] + $schema->validate($request, $fields);

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.collections.index', $collection)->with('status', 'Bozza salvata.');
    }

    public function create(Request $request, string $collection, FormSchema $schema): View
    {
        $config = $this->config($collection);
        $values = $schema->defaults(Documents::itemFields($collection));

        // "Aggiungi qui" accanto a un gruppo di abbonamenti apre il modulo con quel gruppo già scelto.
        if ($collection === 'abbonamenti' && array_key_exists((string) $request->query('gruppo'), Blueprints::PLAN_GROUPS)) {
            $values['gruppo'] = $request->query('gruppo');
        }

        return view('admin.collections.form', [
            'slug' => $collection,
            'config' => $config,
            'item' => null,
            'fields' => Documents::itemFields($collection),
            'values' => $values,
            'library' => Media::latest()->get(),
        ]);
    }

    public function store(Request $request, string $collection, FormSchema $schema): RedirectResponse
    {
        $config = $this->config($collection);
        $entry = $this->entry($config);
        $data = $entry->working();
        $items = array_values((array) ($data['items'] ?? []));

        if (count($items) >= self::MAX_ITEMS) {
            return back()->withErrors(['data' => 'Hai raggiunto il numero massimo di voci ('.self::MAX_ITEMS.').']);
        }

        $item = ['id' => PageEditor::newId('i')] + $schema->validate($request, Documents::itemFields($collection));
        $items[] = $item;
        $data['items'] = $items;

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->to(route('admin.collections.index', $collection).'#'.$item['id'])
            ->with('status', 'Voce aggiunta alla bozza.');
    }

    public function edit(string $collection, string $item): View
    {
        $config = $this->config($collection);
        $entry = $this->entry($config);
        $items = array_values((array) ($entry->working()['items'] ?? []));
        $current = $items[$this->position($items, $item)];

        return view('admin.collections.form', [
            'slug' => $collection,
            'config' => $config,
            'item' => $current,
            'fields' => Documents::itemFields($collection),
            'values' => $current,
            'library' => Media::latest()->get(),
        ]);
    }

    public function update(Request $request, string $collection, string $item, FormSchema $schema): RedirectResponse
    {
        $config = $this->config($collection);
        $entry = $this->entry($config);
        $data = $entry->working();
        $items = array_values((array) ($data['items'] ?? []));
        $index = $this->position($items, $item);

        $items[$index] = ['id' => $item] + $schema->validate($request, Documents::itemFields($collection));
        $data['items'] = $items;

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->to(route('admin.collections.index', $collection).'#'.$item)->with('status', 'Bozza salvata.');
    }

    public function move(Request $request, string $collection, string $item): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $config = $this->config($collection);
        $entry = $this->entry($config);
        $data = $entry->working();
        $items = array_values((array) ($data['items'] ?? []));
        $index = $this->position($items, $item);
        $data['items'] = $collection === 'abbonamenti'
            ? self::moveWithinGroup($items, $index, $direction)
            : PageEditor::move($items, $index, $direction);

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->to(route('admin.collections.index', $collection).'#'.$item);
    }

    public function destroy(Request $request, string $collection, string $item): RedirectResponse
    {
        $config = $this->config($collection);
        $entry = $this->entry($config);
        $data = $entry->working();
        $items = array_values((array) ($data['items'] ?? []));
        array_splice($items, $this->position($items, $item), 1);
        $data['items'] = $items;

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.collections.index', $collection)->with('status', 'Voce tolta dalla bozza.');
    }

    /**
     * Sul sito gli abbonamenti sono divisi per gruppo: una voce si scambia con la vicina dello stesso
     * gruppo, così ogni freccia cambia davvero l'ordine che si vede.
     */
    public static function moveWithinGroup(array $items, int $index, string $direction): array
    {
        $group = $items[$index]['gruppo'] ?? 'abbonamenti';
        $step = $direction === 'up' ? -1 : 1;

        for ($target = $index + $step; $target >= 0 && $target < count($items); $target += $step) {
            if (($items[$target]['gruppo'] ?? 'abbonamenti') === $group) {
                [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
                break;
            }
        }

        return array_values($items);
    }

    private function config(string $collection): array
    {
        return Documents::collection($collection) ?? abort(404);
    }

    private function entry(array $config): ContentEntry
    {
        return ContentEntry::firstOrCreate(['key' => $config['key']], ['type' => ContentEntry::TYPE_DATA]);
    }

    private function position(array $items, string $id): int
    {
        foreach ($items as $index => $item) {
            if (($item['id'] ?? null) === $id) {
                return $index;
            }
        }

        abort(404);
    }
}
