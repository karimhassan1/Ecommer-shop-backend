<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use App\Mail\PasswordResetCodeMail;
use App\Models\ContactMessage;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The transactional emails carry the shop's own name and colours.
 *
 * Customers see "ARSH Wear & Fragrance" in the header of every mail and in the
 * sender field of their inbox, so both come from `config('mail.branding.name')`
 * and `config('mail.from.name')` rather than from APP_NAME. Deriving them from
 * APP_NAME used to leak whatever an older deployment had left in that variable
 * (the shop used to be called something else) straight into the emails, which
 * is what the legacy app name guard below pins down.
 */
class EmailBrandingTest extends TestCase
{
    protected function resetCodeMail(): PasswordResetCodeMail
    {
        return new PasswordResetCodeMail(
            customerName: 'Karim Hassan',
            code: '957856',
            expiresInMinutes: 15,
        );
    }

    /** Send one and hand back the message Symfony actually built. */
    protected function sentMessage(): Email
    {
        Mail::to('customer@example.com')->send($this->resetCodeMail());

        /** @var ArrayTransport $transport */
        $transport = Mail::getSymfonyTransport();

        return $transport->messages()->last()->getOriginalMessage();
    }

    /** The header bar is black, to match the storefront's night palette. */
    public function test_the_mail_header_shows_the_shop_name_on_a_black_bar(): void
    {
        $mail = $this->resetCodeMail();

        $mail->assertSeeInHtml('background:#000000;', false);

        // Escaped for us, so the ampersand in the name is matched as written.
        $mail->assertSeeInHtml('ARSH Wear & Fragrance');
        $mail->assertSeeInHtml('Hi Karim Hassan');
        $mail->assertSeeInHtml('957856');
    }

    public function test_the_old_navy_header_is_gone(): void
    {
        $this->resetCodeMail()
            ->assertDontSeeInHtml('background:#020b44;padding:28px 32px', false);
    }

    /**
     * A leftover APP_NAME must not be able to repaint the mail in the old brand.
     */
    public function test_the_brand_does_not_follow_a_legacy_app_name(): void
    {
        config(['app.name' => 'Rosera Bloom']);

        $mail = $this->resetCodeMail();

        $mail->assertDontSeeInHtml('Rosera');
        $mail->assertSeeInHtml('ARSH Wear & Fragrance');
    }

    /** The name Gmail shows next to the address is the shop's name too. */
    public function test_the_sender_name_is_the_shop_name(): void
    {
        $from = $this->sentMessage()->getHeaders()->get('From');

        $this->assertSame('ARSH Wear & Fragrance', $from->getAddresses()[0]->getName());
    }

    /**
     * A message that is only HTML, with no plain text alternative, is one of the
     * cheapest spam signals a filter can use, so every mail ships both parts.
     */
    public function test_every_mail_has_a_plain_text_alternative(): void
    {
        $message = $this->sentMessage();

        $this->assertNotNull($message->getTextBody(), 'The mail has no text/plain part.');
        $this->assertNotNull($message->getHtmlBody());

        $text = (string) $message->getTextBody();

        $this->assertStringContainsString('957856', $text);
        $this->assertStringContainsString('ARSH wear & fragrance', $text);

        // A text alternative is not HTML: entities must not leak into it.
        $this->assertStringNotContainsString('&amp;', $text);
        $this->assertStringNotContainsString('&copy;', $text);
        $this->assertStringNotContainsString('<td', $text);
    }

    /**
     * A duplicate Reply-To is what shipped when the address was also declared as
     * a mailer-wide `reply_to` in config/mail.php: Laravel sets that globally and
     * the mailable added it again.
     */
    public function test_the_message_has_exactly_one_reply_to_address(): void
    {
        config(['shop.brand.reply_to_address' => 'support@arshwearfragrance.pk']);

        $addresses = [];

        foreach ($this->sentMessage()->getHeaders()->all('Reply-To') as $header) {
            foreach ($header->getAddresses() as $address) {
                $addresses[] = $address->getAddress();
            }
        }

        $this->assertSame(['support@arshwearfragrance.pk'], $addresses);
    }

    /** The contact form is the one mail whose reply belongs to the customer. */
    public function test_a_contact_message_still_replies_to_the_customer(): void
    {
        config(['shop.brand.reply_to_address' => 'support@arshwearfragrance.pk']);

        $contact = new ContactMessage;
        $contact->name = 'Ayesha';
        $contact->email = 'ayesha@example.com';
        $contact->subject = 'Delivery';
        $contact->message = 'Do you deliver to Multan?';

        Mail::to('shop@example.com')->send(new ContactMessageMail($contact));

        $addresses = [];

        foreach (Mail::getSymfonyTransport()->messages()->last()
            ->getOriginalMessage()->getHeaders()->all('Reply-To') as $header) {
            foreach ($header->getAddresses() as $address) {
                $addresses[] = $address->getAddress();
            }
        }

        $this->assertSame(['ayesha@example.com'], $addresses);
    }

    /**
     * A Message-ID on a host that cannot be looked up ("localhost", or an
     * unresolvable placeholder) is scored as a forgery by several rulesets.
     */
    public function test_the_message_id_uses_a_real_domain(): void
    {
        $messageId = (string) $this->sentMessage()->getHeaders()->get('Message-ID')->getBodyAsString();

        $this->assertMatchesRegularExpression('/^<[a-f0-9]+@[a-z0-9.-]+\.[a-z]{2,}>$/i', $messageId);
        $this->assertStringNotContainsString('@localhost', $messageId);
        $this->assertStringNotContainsString('.test>', $messageId);
    }

    /** A resend must not be byte identical to the copy already in the mailbox. */
    public function test_a_resend_gets_a_more_specific_subject(): void
    {
        $subject = $this->resetCodeMail()->envelope()->subject;

        $this->assertStringStartsWith('Your password reset code (', $subject);
        $this->assertStringEndsWith(')', $subject);
    }

    public function test_the_subject_still_says_what_the_mail_is_for(): void
    {
        // The date is appended so a resend is not byte identical to the copy the
        // customer already has; the part before it still says what it is.
        $this->assertStringStartsWith(
            'Your password reset code',
            $this->resetCodeMail()->envelope()->subject,
        );
    }
}
