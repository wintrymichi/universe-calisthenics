<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\Documents;
use App\Content\FormSchema;
use App\Content\PageEditor;
use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(private PageEditor $pages, private AuditLogger $audit) {}

    public function index(): View
    {
        $pages = ContentEntry::where('type', ContentEntry::TYPE_PAGE)
            ->with(['draftAuthor', 'publisher'])
            ->get()
            ->sortBy(fn (ContentEntry $entry) => [
                $entry->slug() === 'home' ? 0 : 1,
                (int) ($entry->working()['meta']['ordine_menu'] ?? 50),
                $entry->label(),
            ]);

        return view('admin.pages.index', ['pages' => $pages]);
    }

    public function create(): View
    {
        return view('admin.pages.create');
    }

    public function store(Request $request): RedirectResponse
    {
        if (! $request->filled('slug')) {
            $request->merge(['slug' => Str::slug((string) $request->input('titolo'))]);
        }

        $data = $request->validate([
            'titolo' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::notIn(Documents::RESERVED_SLUGS)],
        ], [
            'slug.regex' => 'L\'indirizzo può contenere solo lettere minuscole senza accenti, numeri e trattini.',
            'slug.not_in' => 'Questo indirizzo è riservato al sito: scegline un altro.',
        ], ['titolo' => 'titolo', 'slug' => 'indirizzo']);

        $key = ContentEntry::pageKey($data['slug']);

        if (ContentEntry::where('key', $key)->exists()) {
            return back()->withInput()->withErrors(['slug' => 'Esiste già una pagina con questo indirizzo.']);
        }

        $entry = ContentEntry::create(['key' => $key, 'type' => ContentEntry::TYPE_PAGE]);
        $entry->saveDraft([
            'meta' => ['titolo' => $data['titolo'], 'descrizione' => null, 'nel_menu' => false, 'ordine_menu' => 50],
            'sections' => [],
        ], $request->user());

        $this->audit->log('content.created', $entry, $entry->label());

        return redirect()->route('admin.pages.edit', $data['slug'])
            ->with('status', 'Pagina creata come bozza. Aggiungi le sezioni e pubblicala quando è pronta.');
    }

    public function edit(string $slug): View
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);

        return view('admin.pages.edit', [
            'entry' => $entry,
            'slug' => $slug,
            'meta' => $data['meta'],
            'sections' => $data['sections'],
            'metaFields' => Blueprints::pageMeta($slug === 'home'),
            'sectionTypes' => Blueprints::sectionTypes(),
            'isSystem' => in_array($slug, Documents::SYSTEM_PAGES, true),
        ]);
    }

    public function update(Request $request, string $slug, FormSchema $schema): RedirectResponse
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);
        $data['meta'] = [...$data['meta'], ...$schema->validate($request, Blueprints::pageMeta($slug === 'home'))];

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.pages.edit', $slug)->with('status', 'Bozza salvata.');
    }

    /**
     * Toglie la pagina dal sito senza perderla: il contenuto resta come bozza.
     */
    public function unpublish(Request $request, string $slug): RedirectResponse
    {
        abort_if(in_array($slug, Documents::SYSTEM_PAGES, true), 403);

        $entry = $this->pages->entry($slug);
        $entry->forceFill([
            'draft' => $entry->working(),
            'draft_updated_at' => now(),
            'draft_updated_by' => $request->user()->getKey(),
            'published' => null,
            'published_at' => null,
            'published_by' => null,
        ])->save();

        $this->audit->log('content.unpublished', $entry, $entry->label());

        return redirect()->route('admin.pages.edit', $slug)->with('status', 'La pagina non è più sul sito. Resta qui come bozza.');
    }

    public function destroy(string $slug): RedirectResponse
    {
        abort_if(in_array($slug, Documents::SYSTEM_PAGES, true), 403);

        $entry = $this->pages->entry($slug);
        $label = $entry->label();
        $entry->delete();

        $this->audit->log('content.deleted', null, $label);

        return redirect()->route('admin.pages.index')->with('status', $label.' eliminata.');
    }
}
