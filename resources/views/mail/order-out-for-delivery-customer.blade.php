<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>On the way</title>
</head>
<body style="font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; line-height: 1.5; color: #222; max-width: 560px; margin: 0 auto; padding: 24px;">
    <p style="margin: 0 0 8px; font-size: 18px; font-weight: 600;">{{ $storeName }}</p>
    <p style="margin: 0 0 16px;">Your order <strong>{{ $order->order_number }}</strong> is <strong>out for delivery</strong>.</p>
    @if($order->delivery_address)
        <p style="margin: 0 0 16px; font-size: 14px; color: #555;">Delivery address:<br>{{ $order->delivery_address }}</p>
    @endif
    <p style="margin: 0 0 8px; font-size: 14px; color: #555;">Total: <strong>₱{{ number_format((float) $order->grand_total, 2) }}</strong></p>
    <p style="margin: 24px 0 0; font-size: 13px; color: #777;">If you have questions, reply to this email or contact us with your order reference.</p>
</body>
</html>
