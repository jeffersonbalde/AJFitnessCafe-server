<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $order->order_number }}</title>
</head>
<body style="font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; line-height: 1.5; color: #222; max-width: 560px; margin: 0 auto; padding: 24px;">
    <p style="margin: 0 0 8px; font-size: 18px; font-weight: 600;">{{ $storeName }}</p>
    <p style="margin: 0 0 24px; color: #555;">Thank you — your payment was received.</p>

    <table style="width: 100%; border-collapse: collapse; margin-bottom: 16px;">
        <tr>
            <td style="padding: 4px 0; color: #555;">Order reference</td>
            <td style="padding: 4px 0; text-align: right; font-weight: 600;">{{ $order->order_number }}</td>
        </tr>
        <tr>
            <td style="padding: 4px 0; color: #555;">Fulfillment</td>
            <td style="padding: 4px 0; text-align: right;">{{ $order->fulfillment_type }}</td>
        </tr>
        @if($order->fulfillment_type === 'delivery' && $order->delivery_address)
            <tr>
                <td colspan="2" style="padding: 8px 0 4px; color: #555; font-size: 14px;">{{ $order->delivery_address }}</td>
            </tr>
        @endif
    </table>

    <p style="margin: 0 0 8px; font-weight: 600;">Items</p>
    <table style="width: 100%; border-collapse: collapse; font-size: 14px;">
        @foreach($order->items as $line)
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee;">
                    {{ $line->product_name }}
                    @if($line->variant_label)
                        <span style="color: #666;"> · {{ $line->variant_label }}</span>
                    @endif
                    <span style="color: #666;"> × {{ $line->quantity }}</span>
                </td>
                <td style="padding: 8px 0; border-bottom: 1px solid #eee; text-align: right; white-space: nowrap;">
                    ₱{{ number_format((float) $line->line_total, 2) }}
                </td>
            </tr>
        @endforeach
    </table>

    <table style="width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 14px;">
        <tr>
            <td style="padding: 4px 0;">Subtotal</td>
            <td style="padding: 4px 0; text-align: right;">₱{{ number_format((float) $order->subtotal, 2) }}</td>
        </tr>
        @if((float) $order->delivery_fee > 0)
            <tr>
                <td style="padding: 4px 0;">Delivery</td>
                <td style="padding: 4px 0; text-align: right;">₱{{ number_format((float) $order->delivery_fee, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td style="padding: 12px 0 4px; font-weight: 600;">Total paid</td>
            <td style="padding: 12px 0 4px; text-align: right; font-weight: 600;">₱{{ number_format((float) $order->grand_total, 2) }}</td>
        </tr>
    </table>

    <p style="margin: 24px 0 0; font-size: 13px; color: #777;">
        A PDF receipt is attached. Keep your order reference for pickup or delivery updates.
    </p>
</body>
</html>
