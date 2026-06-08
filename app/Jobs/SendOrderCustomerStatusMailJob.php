<?php

namespace App\Jobs;

use App\Mail\OrderOutForDeliveryCustomerMail;
use App\Mail\OrderReadyCustomerMail;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendOrderCustomerStatusMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public int $orderId,
        /** @var 'ready'|'out_for_delivery' */
        public string $kind,
    ) {}

    public function handle(): void
    {
        if ($this->kind !== 'ready' && $this->kind !== 'out_for_delivery') {
            return;
        }

        DB::transaction(function (): void {
            $order = Order::query()
                ->lockForUpdate()
                ->with('items')
                ->find($this->orderId);

            if ($order === null) {
                return;
            }

            $email = trim((string) ($order->customer_email ?? ''));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            if ($this->kind === 'ready' && $order->notified_ready_at !== null) {
                return;
            }

            if ($this->kind === 'out_for_delivery' && $order->notified_out_for_delivery_at !== null) {
                return;
            }

            if ($this->kind === 'ready' && $order->status !== 'ready') {
                return;
            }

            if ($this->kind === 'out_for_delivery' && $order->status !== 'out_for_delivery') {
                return;
            }

            $mailable = $this->kind === 'ready'
                ? new OrderReadyCustomerMail($order)
                : new OrderOutForDeliveryCustomerMail($order);

            Mail::to($email)->send($mailable);

            if ($this->kind === 'ready') {
                $order->notified_ready_at = now();
            } else {
                $order->notified_out_for_delivery_at = now();
            }

            $order->save();
        });
    }
}
