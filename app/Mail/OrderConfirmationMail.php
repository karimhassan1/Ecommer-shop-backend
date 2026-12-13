<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderConfirmationMail extends BrandedMail
{
    /**
     * @param  array{easypaisa?: ?string, jazzcash?: ?string, bank?: ?string}  $payment
     *        The accounts the shipping charge (or a transfer) can be paid to,
     *        filled in by MailService from the shop settings. Empty when the
     *        mailable is built by hand (tests), in which case the payment
     *        section renders without the account list.
     */
    public function __construct(
        public Order $order,
        public array $payment = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your order #'.$this->order->id.' is confirmed',
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing('items.product');

        return new Content(
            view: 'emails.order-confirmation',
            text: 'emails.text.order-confirmation',
            with: [
                'order' => $this->order,
                'payment' => $this->payment,
                'lines' => $this->order->items,
                'accountUrl' => rtrim((string) config('app.frontend_url'), '/').'/account/orders',
            ],
        );
    }
}
