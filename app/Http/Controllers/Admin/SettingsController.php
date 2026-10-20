<?php

namespace App\Http\Controllers\Admin;

use App\Content\Blueprints;
use App\Content\Documents;
use App\Content\FormSchema;
use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Services\Audit\AuditLogger;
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
        $entry->saveDraft($schema->validate($request, Blueprints::settings()), $request->user());
        $audit->log('content.updated', $entry, $entry->label());

        return redirect()->route('admin.settings.edit')->with('status', 'Bozza salvata.');
    }

    private function entry(): ContentEntry
    {
        return ContentEntry::firstOrCreate(['key' => Documents::SETTINGS], ['type' => ContentEntry::TYPE_DATA]);
    }
}
