<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\FormSchema;
use App\Content\PageEditor;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Le sezioni di una pagina: aggiunta, modifica, ordine, eliminazione. Ogni modifica va nella bozza.
 */
class SectionController extends Controller
{
    public function __construct(private PageEditor $pages, private AuditLogger $audit) {}

    public function store(Request $request, string $slug, FormSchema $schema): RedirectResponse
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);

        $type = $request->validate([
            'type' => ['required', 'string', Rule::in(array_keys(Blueprints::sectionTypes()))],
        ], [], ['type' => 'tipo di sezione'])['type'];

        if (count($data['sections']) >= PageEditor::MAX_SECTIONS) {
            return back()->withErrors(['type' => 'Una pagina può avere al massimo '.PageEditor::MAX_SECTIONS.' sezioni.']);
        }

        $section = ['id' => PageEditor::newId(), 'type' => $type, 'data' => $schema->defaults(Blueprints::section($type))];
        $data['sections'][] = $section;

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.sections.edit', [$slug, $section['id']]);
    }

    public function edit(string $slug, string $section): View
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);
        $current = $data['sections'][$this->pages->sectionIndex($data, $section)];
        $fields = Blueprints::section($current['type']);
        abort_if($fields === [], 404);

        return view('admin.sections.edit', [
            'entry' => $entry,
            'slug' => $slug,
            'section' => $current,
            'fields' => $fields,
            'type' => Blueprints::sectionTypes()[$current['type']],
            'library' => Media::latest()->get(),
        ]);
    }

    public function update(Request $request, string $slug, string $section, FormSchema $schema): RedirectResponse
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);
        $index = $this->pages->sectionIndex($data, $section);
        $fields = Blueprints::section($data['sections'][$index]['type']);
        abort_if($fields === [], 404);

        $data['sections'][$index]['data'] = $schema->validate($request, $fields);

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->to(route('admin.pages.edit', $slug).'#'.$section)->with('status', 'Sezione salvata nella bozza.');
    }

    public function move(Request $request, string $slug, string $section): RedirectResponse
    {
        $direction = $request->validate(['direction' => ['required', Rule::in(['up', 'down'])]])['direction'];

        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);
        $data['sections'] = PageEditor::move($data['sections'], $this->pages->sectionIndex($data, $section), $direction);

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->to(route('admin.pages.edit', $slug).'#'.$section);
    }

    public function destroy(Request $request, string $slug, string $section): RedirectResponse
    {
        $entry = $this->pages->entry($slug);
        $data = $this->pages->working($entry);
        array_splice($data['sections'], $this->pages->sectionIndex($data, $section), 1);

        $entry->saveDraft($data, $request->user());
        $this->audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.pages.edit', $slug)->with('status', 'Sezione tolta dalla bozza.');
    }
}
