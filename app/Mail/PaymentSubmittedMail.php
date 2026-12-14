<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "The customer says they have paid" notice for the shop owner.
 *
 * Shipping is prepaid: the parcel goes to the courier only once the charge
 * has arrived. The customer quotes the transaction id from their payment app
 * (at checkout, or later from their order page — a correction arrives with
 * the stale id attached), and this mail is what lets the owner verify it
 * against the EasyPaisa / JazzCash / bank statement and take action.
 */
class PaymentSubmittedMail extends BrandedMail
{
    public function __construct(
        public Order $order,
        public ?string $previous = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->previous ? 'Payment id updated' : 'Payment id received')
                .' for order #'.$this->order->id,
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing(['items.product.seller', 'user']);

        return new Content(
            view: 'emails.payment-submitted',
            text: 'emails.text.payment-submitted',
            with: [
                'order' => $this->order,
                'previous' => $this->previous,
                'ordersUrl' => rtrim((string) config('app.frontend_url'), '/').'/admin/orders',
            ],
        );
    }
}
