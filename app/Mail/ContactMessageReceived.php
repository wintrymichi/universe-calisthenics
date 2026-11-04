<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Str;

/**
 * Email alla palestra con un messaggio arrivato dal sito. «Rispondi» scrive direttamente
 * a chi l'ha mandato (Reply-To). Solo testo: niente HTML scritto da sconosciuti.
 */
class ContactMessageReceived extends Mailable
{
    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: 'Messaggio dal sito: '.Str::limit($this->contactMessage->title(), 80),
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.contact-message',
            with: [
                'msg' => $this->contactMessage,
                'url' => route('admin.messages.show', $this->contactMessage),
            ],
        );
    }
}
