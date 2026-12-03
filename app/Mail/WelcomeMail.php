<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class WelcomeMail extends BrandedMail
{
    public function __construct(
        public string $customerName,
        public string $shopUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Welcome to '.$this->brandName().'!',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.welcome',
            text: 'emails.text.welcome',
            with: [
                'customerName' => $this->customerName,
                'shopUrl' => $this->shopUrl,
            ],
        );
    }
}
