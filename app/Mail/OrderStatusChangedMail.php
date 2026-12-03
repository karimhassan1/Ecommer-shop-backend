<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class OrderStatusChangedMail extends BrandedMail
{
    public function __construct(
        public Order $order,
        public string $previousStatus,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Update on your order #'.$this->order->id,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-status',
            text: 'emails.text.order-status',
            with: [
                'order' => $this->order,
                'previousStatus' => $this->previousStatus,
                'statusLabel' => config('shop.order_statuses.'.$this->order->status, $this->order->status),
                'accountUrl' => rtrim((string) config('app.frontend_url'), '/').'/account/orders',
            ],
        );
    }
}
