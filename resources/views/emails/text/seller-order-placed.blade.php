You have a new order

Hi {{ $seller->name }},

Order #{{ $order->id }} includes {{ $lines->count() }} of your product line(s).
Please prepare them for dispatch.

YOUR ITEMS
@foreach ($lines as $line)
- {{ $line->display_name }}@if ($line->variant_label) ({{ $line->variant_label }})@endif
  Qty {{ $line->quantity }} = {{ number_format((float) $line->line_total, 2) }}
@if ($line->sku)
  SKU {{ $line->sku }}
@endif
@endforeach

Your subtotal: {{ number_format($sellerTotal, 2) }}

SHIP TO
{{ $order->name }}
{{ $order->street }}, {{ $order->city }}
{{ $order->province }} {{ $order->postal_code }}
{{ $order->phone }}

Open my orders: {{ $dashboardUrl }}

@include('emails.text.footer')
