<?php

namespace App\Mail;

use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The six digit code that finishes a password reset.
 *
 * There is no reset link in this mail on purpose: the customer types the code
 * on the "reset password" screen together with their new password, so the mail
 * works on whatever device they read it on.
 */
class PasswordResetCodeMail extends BrandedMail
{
    public function __construct(
        public string $customerName,
        public string $code,
        public int $expiresInMinutes = 15,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            // Dated because the same customer can ask for a second code an hour
            // after the first: two identical subjects in one mailbox is exactly
            // the pattern a bulk filter looks for.
            subject: $this->datedSubject('Your password reset code'),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.password-reset-code',
            text: 'emails.text.password-reset-code',
            with: [
                'customerName' => $this->customerName,
                'code' => $this->code,
                'expiresInMinutes' => $this->expiresInMinutes,
                'resetUrl' => rtrim((string) config('app.frontend_url'), '/').'/reset-password',
            ],
        );
    }
}
