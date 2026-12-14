Payment id {{ $previous ? 'updated' : 'received' }}

{{ $order->user?->name ?? $order->name }} quoted a transaction id for order
#{{ $order->id }}. Verify it against your {{ $order->payment_method_label }}
statement, then hand the parcel to the courier.

Order: #{{ $order->id }} · {{ number_format((float) $order->total_amount, 2) }}
Customer: {{ $order->user?->name ?? $order->name }} · {{ $order->phone }}
Payment: {{ $order->payment_method_label }}
Transaction id: {{ $order->transaction_id }}
@if ($previous)
Previously quoted: {{ $previous }} (no longer valid)
@endif

Open admin orders: {{ $ordersUrl }}

@include('emails.text.footer')
