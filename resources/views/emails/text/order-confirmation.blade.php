Thank you for your order!

Order #{{ $order->id }} is confirmed and we are getting it ready.

ITEMS
@foreach ($lines as $line)
- {{ $line->display_name }}@if ($line->variant_label) ({{ $line->variant_label }})@endif
  Qty {{ $line->quantity }} x {{ number_format((float) $line->price, 2) }} = {{ number_format((float) $line->line_total, 2) }}
@if ($line->sku)
  SKU {{ $line->sku }}
@endif
@if ((float) $line->discount_value > 0)
  {{ number_format((float) $line->list_price_value, 2) }} each, you saved {{ number_format((float) $line->savings, 2) }}
@endif
@endforeach

Total: {{ number_format((float) $order->total_amount, 2) }}

PAYMENT & DELIVERY
Your order is confirmed and being prepared for dispatch.
We will call or WhatsApp you on {{ $order->phone }} if we need anything.
@if (!empty($payment['easypaisa']))
EasyPaisa: {{ $payment['easypaisa'] }}
@endif
@if (!empty($payment['jazzcash']))
JazzCash: {{ $payment['jazzcash'] }}
@endif
@if (!empty($payment['bank']))
Bank: {{ $payment['bank'] }}
@endif

Returns: unused items can be returned within 7 days of delivery — the return
shipping is charged to the customer.

SHIPPING TO
{{ $order->name }}
{{ $order->street }}, {{ $order->city }}
{{ $order->province }} {{ $order->postal_code }}
{{ $order->phone }}

Track my order: {{ $accountUrl }}

@include('emails.text.footer')
