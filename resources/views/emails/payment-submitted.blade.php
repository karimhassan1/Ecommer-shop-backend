@extends('emails.layout')

@section('title', 'Payment id received')

@section('preheader', 'Order #'.$order->id.' — transaction id '.$order->transaction_id)

@section('content')
    <h1 style="margin:0 0 8px 0;font-size:24px;color:#020b44;">
        Payment id {{ $previous ? 'updated' : 'received' }}
    </h1>

    <p style="margin:0 0 20px 0;font-size:15px;line-height:24px;color:#4b5563;">
        {{ $order->user?->name ?? $order->name }} quoted a transaction id for
        order <strong>#{{ $order->id }}</strong>. Verify it against your
        {{ $order->payment_method_label }} statement, then hand the parcel to
        the courier.
    </p>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px 0;border:1px solid #ece9f1;border-radius:12px;overflow:hidden;">
        <tr style="background:#f7f5fb;">
            <th align="left" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;width:160px;">What</th>
            <th align="left" style="padding:12px 16px;font-size:12px;letter-spacing:0.6px;text-transform:uppercase;color:#6b7280;">Detail</th>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:13px;color:#6b7280;border-top:1px solid #f1eef5;">Order</td>
            <td style="padding:10px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                #{{ $order->id }} · {{ number_format((float) $order->total_amount, 2) }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:13px;color:#6b7280;border-top:1px solid #f1eef5;">Customer</td>
            <td style="padding:10px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                {{ $order->user?->name ?? $order->name }} · {{ $order->phone }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:13px;color:#6b7280;border-top:1px solid #f1eef5;">Payment</td>
            <td style="padding:10px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                {{ $order->payment_method_label }}
            </td>
        </tr>
        <tr>
            <td style="padding:10px 16px;font-size:13px;color:#6b7280;border-top:1px solid #f1eef5;">Transaction id</td>
            <td style="padding:10px 16px;font-size:14px;color:#2f2f36;border-top:1px solid #f1eef5;">
                <strong style="font-family:'Courier New',Courier,monospace;font-size:16px;color:#020b44;">{{ $order->transaction_id }}</strong>
            </td>
        </tr>
        @if ($previous)
            <tr>
                <td style="padding:10px 16px;font-size:13px;color:#6b7280;border-top:1px solid #f1eef5;">Previously quoted</td>
                <td style="padding:10px 16px;font-size:14px;color:#9aa0ac;border-top:1px solid #f1eef5;">
                    {{ $previous }} — no longer valid
                </td>
            </tr>
        @endif
    </table>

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
