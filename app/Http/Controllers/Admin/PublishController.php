<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentEntry;
use App\Models\ContentRevision;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pubblicazione delle bozze, scarto delle modifiche e ripristino delle versioni precedenti.
 */
class PublishController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function publish(Request $request, ContentEntry $entry): RedirectResponse
    {
        if (! $entry->hasDraft()) {
            return redirect()->to($entry->editUrl())->with('status', 'Non ci sono modifiche da pubblicare.');
        }

        $entry->publish($request->user());
        $this->audit->log('content.published', $entry, $entry->label());

        return redirect()->to($entry->editUrl())->with('status', 'Pubblicato: le modifiche sono online.');
    }

    public function discard(ContentEntry $entry): RedirectResponse
    {
        // Una pagina mai pubblicata non ha una versione a cui tornare: si elimina dalla lista delle pagine.
        if (! $entry->isPublished()) {
            return redirect()->to($entry->editUrl())->withErrors(['draft' => 'Questo contenuto non è mai stato pubblicato: non c\'è una versione a cui tornare.']);
        }

        $entry->discardDraft();
        $this->audit->log('content.discarded', $entry, $entry->label());

        return redirect()->to($entry->editUrl())->with('status', 'Modifiche scartate: resta la versione pubblicata.');
    }

    public function revisions(ContentEntry $entry): View
    {
        return view('admin.content.revisions', [
            'entry' => $entry,
            'revisions' => $entry->revisions()->with('publisher')->paginate(20),
        ]);
    }

    public function restore(Request $request, ContentEntry $entry, ContentRevision $revision): RedirectResponse
    {
        $entry->restoreRevision($revision, $request->user());
        $this->audit->log('content.restored', $entry, $entry->label().' (versione del '.$revision->published_at->timezone(config('app.timezone'))->format('d.m.Y H:i').')');

        return redirect()->to($entry->editUrl())
            ->with('status', 'La versione del '.$revision->published_at->timezone(config('app.timezone'))->format('d.m.Y H:i').' è ora la bozza. Guardala in anteprima e pubblicala se va bene.');
    }
}
