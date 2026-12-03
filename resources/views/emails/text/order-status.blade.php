Your order is now {{ $statusLabel }}

Hi {{ $order->name }},

The status of order #{{ $order->id }} changed from
{{ config('shop.order_statuses.'.$previousStatus, $previousStatus) }} to
{{ $statusLabel }}.

@if ($order->tracking_number)
Tracking number: {{ $order->tracking_number }}

@endif
Order total: {{ number_format((float) $order->total_amount, 2) }}

View order details: {{ $accountUrl }}

@include('emails.text.footer')
