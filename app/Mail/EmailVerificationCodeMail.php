<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The six digit code that finishes email verification.
 *
 * The customer types this into the verification page, and it is the only thing
 * in the message, which keeps the mail small and easy to read on a phone.
 */
class EmailVerificationCodeMail extends BrandedMail
{
    public function __construct(
        public string $customerName,
        public string $code,
        public int $expiresInMinutes = 15,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->datedSubject('Your email verification code'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.verify-email-code',
            text: 'emails.text.verify-email-code',
            with: [
                'customerName' => $this->customerName,
                'code' => $this->code,
                'expiresInMinutes' => $this->expiresInMinutes,
                'verifyUrl' => rtrim((string) config('app.frontend_url'), '/').'/auth/verify-email',
            ],
        );
    }
}
