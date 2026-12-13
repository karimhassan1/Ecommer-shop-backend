<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * "A new order came in" report for the shop owner (`ADMIN_EMAIL`).
 *
 * Unlike the seller's copy, which only ever shows the lines that seller owns,
 * this one always carries the *whole* order: every line with who sells it,
 * the charges, the payment method and the delivery address — including the
 * shop owned lines that no seller is notified about.
 *
 * When the owner's address is also one of the sellers' (one person wearing
 * two hats) MailService sends only this mail to that inbox: the summary
 * already contains the seller's lines, so a seller copy would duplicate it.
 */
class AdminOrderPlacedMail extends BrandedMail
{
    public function __construct(
        public Order $order,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New order #'.$this->order->id.' received',
        );
    }

    public function content(): Content
    {
        $this->order->loadMissing(['items.product.seller', 'user']);

        return new Content(
            view: 'emails.admin-order-placed',
            text: 'emails.text.admin-order-placed',
            with: [
                'order' => $this->order,
                'lines' => $this->order->items,
                'ordersUrl' => rtrim((string) config('app.frontend_url'), '/').'/admin/orders',
            ],
        );
    }
}
