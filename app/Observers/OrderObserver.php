<?php

namespace App\Observers;

use App\Jobs\SendOrderCustomerStatusMailJob;
use App\Jobs\SendOrderPaidReceiptJob;
use App\Models\Order;

class OrderObserver
{
    public function saved(Order $order): void
    {
        $this->dispatchPaidReceiptIfNeeded($order);
        $this->dispatchCustomerFulfillmentEmailIfNeeded($order);
    }

    private function dispatchPaidReceiptIfNeeded(Order $order): void
    {
        if ($order->status !== 'paid') {
            return;
        }

        $email = trim((string) ($order->customer_email ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if ($order->wasRecentlyCreated) {
            SendOrderPaidReceiptJob::dispatch($order->id);

            return;
        }

        if ($order->wasChanged('status')) {
            SendOrderPaidReceiptJob::dispatch($order->id);
        }
    }

    private function dispatchCustomerFulfillmentEmailIfNeeded(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $email = trim((string) ($order->customer_email ?? ''));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        if ($order->status === 'ready') {
            SendOrderCustomerStatusMailJob::dispatch($order->id, 'ready');
        }

        if ($order->status === 'out_for_delivery') {
            SendOrderCustomerStatusMailJob::dispatch($order->id, 'out_for_delivery');
        }
    }
}
