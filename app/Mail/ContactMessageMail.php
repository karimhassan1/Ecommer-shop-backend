<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class ContactMessageMail extends BrandedMail
{
    public function __construct(
        public ContactMessage $contact,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New contact message: '.$this->contact->subject,
            // The one mail whose reply belongs to the customer, not the shop.
            // BrandedMail keeps a Reply-To the mailable set itself, so the
            // configured support mailbox never replaces this.
            replyTo: [$this->contact->email],
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.contact-message',
            text: 'emails.text.contact-message',
            with: [
                'contact' => $this->contact,
            ],
        );
    }
}
