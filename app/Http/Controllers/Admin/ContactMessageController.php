<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Services\Audit\AuditLogger;
use App\Services\Contact\ContactMessageNotifier;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Messaggi arrivati dal modulo di contatto del sito: elenco, lettura, eliminazione.
 * Aprire un messaggio lo segna come letto; si può rimettere tra quelli da leggere.
 */
class ContactMessageController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request, ContactMessageNotifier $notifier): View
    {
        $status = $request->query('stato') === 'da-leggere' ? 'da-leggere' : 'tutti';
        $search = is_string($request->query('q')) ? Str::limit(trim($request->query('q')), 100, '') : '';
        $like = '%'.addcslashes(Str::lower($search), '%_\\').'%';

        $messages = ContactMessage::query()
            ->when($status === 'da-leggere', fn ($query) => $query->unread())
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereRaw('lower(name) like ?', [$like])
                ->orWhereRaw('lower(email) like ?', [$like])
                ->orWhereRaw('lower(subject) like ?', [$like])))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.messages.index', [
            'messages' => $messages,
            'status' => $status,
            'search' => $search,
            'unread' => ContactMessage::unread()->count(),
            'recipient' => $notifier->recipient(),
            'retention' => (int) config('contact.retention_months'),
        ]);
    }

    public function show(Request $request, ContactMessage $message): View
    {
        if (! $message->isRead()) {
            $message->forceFill(['read_at' => now(), 'read_by' => $request->user()->getKey()])->save();
        }

        return view('admin.messages.show', [
            'message' => $message->load('reader'),
            'replySubject' => 'Re: '.$message->title(),
        ]);
    }

    public function markUnread(ContactMessage $message): RedirectResponse
    {
        $message->forceFill(['read_at' => null, 'read_by' => null])->save();

        return redirect()->route('admin.messages.index')->with('status', 'Messaggio rimesso tra quelli da leggere.');
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        // Nel registro niente nome né email di chi ha scritto: solo il giorno del messaggio.
        $this->audit->log('message.deleted', $message, 'Messaggio del '.Format::dateTime($message->created_at));
        $message->delete();

        return redirect()->route('admin.messages.index')->with('status', 'Messaggio eliminato.');
    }
}
