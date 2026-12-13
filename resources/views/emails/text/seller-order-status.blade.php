Order #{{ $order->id }} is now {{ $order->status_label }}

Hi {{ $seller->name }},

An order with your products moved from {{ $previousLabel }} to
{{ $order->status_label }}.

YOUR ITEMS
@foreach ($lines as $line)
- {{ $line->display_name }}@if ($line->variant_label) ({{ $line->variant_label }})@endif
  Qty {{ $line->quantity }} = {{ number_format((float) $line->line_total, 2) }}
@endforeach

Your subtotal: {{ number_format((float) $lines->sum(fn ($line) => (float) $line->line_total), 2) }}

Open my orders: {{ $dashboardUrl }}

@include('emails.text.footer')
