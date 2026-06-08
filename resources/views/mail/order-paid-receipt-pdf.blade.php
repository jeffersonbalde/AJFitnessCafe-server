<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 18px; margin: 0 0 12px; }
        .muted { color: #555; }
        table.items { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.items td { padding: 6px 4px; border-bottom: 1px solid #ddd; }
        table.totals { width: 100%; border-collapse: collapse; margin-top: 12px; }
        table.totals td { padding: 4px; }
        .right { text-align: right; }
        .strong { font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $storeName }}</h1>
    <p class="muted">Payment receipt</p>
    <p><span class="muted">Reference:</span> <strong>{{ $order->order_number }}</strong></p>
    <p><span class="muted">Date:</span> {{ $order->updated_at?->timezone(config('app.timezone'))->format('Y-m-d H:i') ?? '' }}</p>
    <p><span class="muted">Customer:</span> {{ $order->customer_name }}</p>
    <p><span class="muted">Phone:</span> {{ $order->customer_phone }}</p>
    <p><span class="muted">Fulfillment:</span> {{ $order->fulfillment_type }}</p>
    @if($order->fulfillment_type === 'delivery' && $order->delivery_address)
        <p><span class="muted">Address:</span> {{ $order->delivery_address }}</p>
    @endif

    <table class="items">
        <tr>
            <td class="strong">Item</td>
            <td class="strong right">Amount</td>
        </tr>
        @foreach($order->items as $line)
            <tr>
                <td>
                    {{ $line->product_name }}
                    @if($line->variant_label) · {{ $line->variant_label }} @endif
                    × {{ $line->quantity }}
                </td>
                <td class="right">₱{{ number_format((float) $line->line_total, 2) }}</td>
            </tr>
        @endforeach
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal</td>
            <td class="right">₱{{ number_format((float) $order->subtotal, 2) }}</td>
        </tr>
        @if((float) $order->delivery_fee > 0)
            <tr>
                <td>Delivery</td>
                <td class="right">₱{{ number_format((float) $order->delivery_fee, 2) }}</td>
            </tr>
        @endif
        <tr>
            <td class="strong">Total paid</td>
            <td class="right strong">₱{{ number_format((float) $order->grand_total, 2) }}</td>
        </tr>
    </table>
</body>
</html>
