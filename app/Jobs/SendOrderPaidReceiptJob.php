<?php

namespace App\Jobs;

use App\Mail\OrderPaidReceiptMail;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendOrderPaidReceiptJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $orderId) {}

    public function handle(): void
    {
        DB::transaction(function (): void {
            $order = Order::query()
                ->lockForUpdate()
                ->with('items')
                ->find($this->orderId);

            if ($order === null || $order->status !== 'paid' || $order->receipt_sent_at !== null) {
                return;
            }

            $email = trim((string) ($order->customer_email ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            Mail::to($email)->send(new OrderPaidReceiptMail($order));

            $order->receipt_sent_at = now();
            $order->save();
        });
    }
}
