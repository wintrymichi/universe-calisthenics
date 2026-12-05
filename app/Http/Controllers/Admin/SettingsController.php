<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\Documents;
use App\Content\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Services\Audit\AuditLogger;
use App\Support\Analytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Indirizzo, contatti, orari di apertura e social.
 */
class SettingsController extends Controller
{
    public function edit(FormSchema $schema): View
    {
        $entry = $this->entry();

        return view('admin.settings.edit', [
            'entry' => $entry,
            'fields' => Blueprints::settings(),
            'values' => $entry->working() ?: $schema->defaults(Blueprints::settings()),
        ]);
    }

    public function update(Request $request, FormSchema $schema, AuditLogger $audit): RedirectResponse
    {
        $entry = $this->entry();

        // Si può incollare lo snippet di Google intero: resta solo l'ID, che deve avere la forma giusta.
        $data = $request->input('data');
        if (is_array($data) && is_string($data['google_analytics'] ?? null)) {
            $request->merge(['data' => [...$data, 'google_analytics' => Analytics::extractId($data['google_analytics'])]]);
        }

        $entry->saveDraft($schema->validate($request, Blueprints::settings(), [
            'data.google_analytics' => ['nullable', 'regex:'.Analytics::PATTERN],
        ]), $request->user());
        $audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.settings.edit')->with('status', 'Bozza salvata.');
    }

    private function entry(): ContentEntry
    {
        return ContentEntry::firstOrCreate(['key' => Documents::SETTINGS], ['type' => ContentEntry::TYPE_DATA]);
    }
}
