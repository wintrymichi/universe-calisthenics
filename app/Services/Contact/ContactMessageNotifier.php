<?php

namespace App\Services\Contact;

use App\Content\Documents;
use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use App\Models\ContentEntry;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avviso per email di un nuovo messaggio dal modulo di contatto, all'indirizzo scelto in
 * «Contatti e impostazioni» (o, se manca, all'email della palestra). Il messaggio è già nel
 * pannello: se la posta non funziona non si perde nulla, e l'errore finisce nel log.
 */
class ContactMessageNotifier
{
    public function recipient(): ?string
    {
        $settings = (array) (ContentEntry::where('key', Documents::SETTINGS)->first()?->published ?? []);
        $address = trim((string) (($settings['email_messaggi'] ?? '') ?: ($settings['email'] ?? '')));

        return filter_var($address, FILTER_VALIDATE_EMAIL) ? $address : null;
    }

    public function send(int $id): void
    {
        $message = ContactMessage::find($id);
        $recipient = $this->recipient();

        if ($message === null || $recipient === null) {
            return;
        }

        try {
            Mail::to($recipient)->send(new ContactMessageReceived($message));
        } catch (Throwable $e) {
            // Senza indirizzi email nel log: il messaggio di un server di posta spesso li contiene.
            Log::error('Avviso del messaggio dal sito non inviato: '.$e::class.': '
                .preg_replace('/[^\s<>"\'()]+@[^\s<>"\'()]+/', '[email]', $e->getMessage()));
        }
    }
}
