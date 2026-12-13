@extends('emails.layout')

@section('title', 'New order')

@section('preheader', 'Order #'.$order->id.' — '.$lines->count().' line(s), '.number_format((float) $order->total_amount, 2).' total')

@section('content')
    <h1 style="margin:0 0 8px 0;font-size:24px;color:#020b44;">New order received</h1>

    <p style="margin:0 0 20px 0;font-size:15px;line-height:24px;color:#4b5563;">
        Order <strong>#{{ $order->id }}</strong> was just placed
        @if ($order->user)
            by <strong>{{ $order->user->name }}</strong>
        @endif
        — {{ $lines->count() }} line(s), {{ number_format((float) $order->total_amount, 2) }} in total.
        @if ($order->payment_method)
            Payment: {{ $order->payment_method_label }}.
        @endif
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px 0;border:1px solid #ece9f1;border-radius:12px;overflow:hidden;">
        <tr style="background:#f7f5fb;">
            <th align="left" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;">Item</th>
            <th align="left" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;">Sold by</th>
            <th align="center" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;">Qty</th>
            <th align="right" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;">Total</th>
        </tr>

        @foreach ($lines as $line)
            <tr>
                <td style="padding:12px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                    {{-- Snapshot from checkout, so a later rename cannot rewrite this report. --}}
                    {{ $line->display_name }}
                    @if ($line->variant_label)
                        <div style="font-size:12px;color:#6b7280;">{{ $line->variant_label }}</div>
                    @endif
                    @if ($line->sku)
                        <div style="font-size:11px;color:#9aa0ac;">SKU {{ $line->sku }}</div>
                    @endif
                </td>
                <td style="padding:12px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                    {{-- A line with no seller is shop stock; the owner fulfils it themselves. --}}
                    {{ $line->product?->seller?->name ?? 'Shop' }}
                </td>
                <td align="center" style="padding:12px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                    {{ $line->quantity }}
                </td>
                <td align="right" style="padding:12px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                    {{ number_format((float) $line->line_total, 2) }}
                </td>
            </tr>
        @endforeach

        <tr>
            <td colspan="3" align="right" style="padding:14px 16px;font-size:14px;font-weight:600;color:#020b44;border-top:1px solid #ece9f1;">
                Subtotal
            </td>
            <td align="right" style="padding:14px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #ece9f1;">
                {{ number_format((float) $order->subtotal, 2) }}
            </td>
        </tr>

        @if ((float) $order->shipping_amount > 0)
            <tr>
                <td colspan="3" align="right" style="padding:8px 16px;font-size:14px;color:#4b5563;">
                    Shipping
                </td>
                <td align="right" style="padding:8px 16px;font-size:14px;color:#2f2f36;">
                    {{ number_format((float) $order->shipping_amount, 2) }}
                </td>
            </tr>
        @endif

        @if ((float) $order->cod_fee > 0)
            <tr>
                <td colspan="3" align="right" style="padding:8px 16px;font-size:14px;color:#4b5563;">
                    Cash on delivery fee
                </td>
                <td align="right" style="padding:8px 16px;font-size:14px;color:#2f2f36;">
                    {{ number_format((float) $order->cod_fee, 2) }}
                </td>
            </tr>
        @endif

        <tr>
            <td colspan="3" align="right" style="padding:14px 16px;font-size:14px;font-weight:600;color:#020b44;border-top:1px solid #ece9f1;">
                Total
            </td>
            <td align="right" style="padding:14px 16px;font-size:16px;font-weight:700;color:#cd69da;border-top:1px solid #ece9f1;">
                {{ number_format((float) $order->total_amount, 2) }}
            </td>
        </tr>
    </table>

    <h2 style="margin:0 0 8px 0;font-size:15px;color:#020b44;">Ship to</h2>
    <p style="margin:0 0 24px 0;font-size:14px;line-height:22px;color:#4b5563;">
        {{ $order->name }}<br>
        {{ $order->street }}, {{ $order->city }}<br>
        {{ $order->province }} {{ $order->postal_code }}<br>
        {{ $order->phone }}
        @if ($order->email)
            <br>{{ $order->email }}
        @endif
    </p>

    @if ($order->transaction_id)
        <p style="margin:0 0 24px 0;font-size:14px;line-height:22px;color:#4b5563;">
            Payment reference: <strong>{{ $order->transaction_id }}</strong>
        </p>
    @endif

    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0;">
        <tr>
            <td style="border-radius:10px;background:#020b44;">
                <a href="{{ $ordersUrl }}" style="display:inline-block;padding:14px 28px;color:#ffffff;font-size:15px;font-weight:600;text-decoration:none;">
                    Open admin orders
                </a>
            </td>
        </tr>
    </table>
@endsection
