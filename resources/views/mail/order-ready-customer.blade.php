<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Order ready</title>
</head>
<body style="font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; line-height: 1.5; color: #222; max-width: 560px; margin: 0 auto; padding: 24px;">
    <p style="margin: 0 0 8px; font-size: 18px; font-weight: 600;">{{ $storeName }}</p>
    @if($order->fulfillment_type === 'pickup')
        <p style="margin: 0 0 16px;">Good news — your order <strong>{{ $order->order_number }}</strong> is ready for <strong>pickup</strong>.</p>
    @else
        <p style="margin: 0 0 16px;">Good news — your order <strong>{{ $order->order_number }}</strong> is ready. We’re getting it ready for delivery to you.</p>
    @endif
    <p style="margin: 0 0 8px; font-size: 14px; color: #555;">Total paid: <strong>₱{{ number_format((float) $order->grand_total, 2) }}</strong></p>
    @if($order->fulfillment_type === 'delivery' && $order->delivery_address)
        <p style="margin: 16px 0 0; font-size: 14px; color: #555;">Delivery address:<br>{{ $order->delivery_address }}</p>
    @endif
    <p style="margin: 24px 0 0; font-size: 13px; color: #777;">Please bring your order reference if you’re picking up. Thank you for ordering with us.</p>
</body>
</html>
