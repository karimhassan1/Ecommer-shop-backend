<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * The shared shape of every transactional email.
 *
 * Three things decide whether mail reaches an inbox, and all three live here so
 * no template can forget them:
 *
 *  1. the name and address in the From header are the shop's, written the way a
 *     human writes them ("ARSH Wear & Fragrance <hello@…>," not "hello@…");
 *  2. every message carries a Date and a Message-ID. Some SMTP providers leave
 *     them to the client, and a message with a missing or unusable Message-ID is
 *     one of the oldest spam signals there is;
 *  3. replies go to a mailbox that accepts replies. The From address is the
 *     domain's sending identity; the Reply-To is where an answer should land.
 *
 * The text/plain version of each mail is picked up by the `Content::$text` view
 * the subclass declares. A message that is only HTML, with no plain text
 * alternative, is measurably more likely to be filtered.
 */
abstract class BrandedMail extends Mailable
{
    use Queueable, SerializesModels;

    /** The shop's name, spelled out for prose and for the From header. */
    protected function brandName(): string
    {
        return (string) config('shop.brand.name');
    }

    /**
     * The standard headers, returned as a `Mailables\Headers`.
     *
     * The Message-ID is built from a random value plus `@` and the sending DNS
     * name, which is the shape a receiving server expects; a bare hash, or one
     * on a domain the sender does not own, is rejected or scored as spoofing.
     */
    public function headers(): Headers
    {
        return new Headers(
            messageId: $this->messageId(),
        );
    }

    /**
     * Run after Laravel has hydrated the envelope, so a Reply-To declared by a
     * subclass (the contact form answers the customer, not the shop) is never
     * overwritten, while every other mail gains one from config.
     */
    public function send($mailer)
    {
        $replyTo = (string) config('shop.brand.reply_to_address');

        // The envelope is inspected as well as the property: hydration happens
        // inside parent::send(), so at this point a subclass's `replyTo:` is only
        // visible on the envelope. Checking the property alone gave the contact
        // form two Reply-To addresses (the customer and the shop).
        $alreadySet = $this->replyTo !== []
            || (method_exists($this, 'envelope') && $this->envelope()->replyTo !== []);

        if ($replyTo !== '' && ! $alreadySet) {
            $this->replyTo($replyTo, (string) config('shop.brand.reply_to_name'));
        }

        return parent::send($mailer);
    }

    protected function messageId(): string
    {
        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);

        // A host a receiver cannot look up ("localhost", or a `.test`
        // placeholder) is scored as a forgery by several rulesets, so in that
        // case the domain the mail is actually sent from is used instead.
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.test')) {
            $host = substr((string) strrchr((string) config('mail.from.address'), '@'), 1) ?: 'localhost';
        }

        return bin2hex(random_bytes(16)).'@'.$host;
    }

    /**
     * A subject that still says what the message is about, but is not identical
     * to every earlier copy of it: `Verification code (12 Mar 2026)`.
     *
     * Used where the same customer can legitimately receive the same subject
     * twice (a verification code they did not receive, a password reset they
     * asked for again). Two byte identical subjects an hour apart are a
     * canonical bulk-mail fingerprint.
     */
    protected function datedSubject(string $subject): string
    {
        if (! config('shop.brand.date_suffix')) {
            return $subject;
        }

        return $subject.' ('.now()->format('j M Y').')';
    }
}
