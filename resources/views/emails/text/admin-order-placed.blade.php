New order received

Order #{{ $order->id }} was just placed @if ($order->user) by {{ $order->user->name }} @endif — {{ $lines->count() }} line(s), {{ number_format((float) $order->total_amount, 2) }} in total.
@if ($order->payment_method)
Payment: {{ $order->payment_method_label }}
@endif

ITEMS
@foreach ($lines as $line)
- {{ $line->display_name }}@if ($line->variant_label) ({{ $line->variant_label }})@endif
  Sold by: {{ $line->product?->seller?->name ?? 'Shop' }}
  Qty {{ $line->quantity }} x {{ number_format((float) $line->price, 2) }} = {{ number_format((float) $line->line_total, 2) }}
@if ($line->sku)
  SKU {{ $line->sku }}
@endif
@endforeach

Subtotal: {{ number_format((float) $order->subtotal, 2) }}
@if ((float) $order->shipping_amount > 0)
Shipping: {{ number_format((float) $order->shipping_amount, 2) }}
@endif
@if ((float) $order->cod_fee > 0)
Cash on delivery fee: {{ number_format((float) $order->cod_fee, 2) }}
@endif
Total: {{ number_format((float) $order->total_amount, 2) }}

SHIP TO
{{ $order->name }}
{{ $order->street }}, {{ $order->city }}
{{ $order->province }} {{ $order->postal_code }}
{{ $order->phone }}
@if ($order->email)
{{ $order->email }}
@endif
@if ($order->transaction_id)
Payment reference: {{ $order->transaction_id }}
@endif

Open admin orders: {{ $ordersUrl }}

@include('emails.text.footer')
