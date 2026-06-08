<?php

namespace App\Http\Resources;

use App\Services\OrderStatusTransition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'customer_email' => $this->customer_email,
            'fulfillment_type' => $this->fulfillment_type,
            'delivery_address' => $this->delivery_address,
            'notes' => $this->notes,
            'subtotal' => (string) $this->subtotal,
            'delivery_fee' => (string) $this->delivery_fee,
            'grand_total' => (string) $this->grand_total,
            'status' => $this->status,
            'payment_method' => $this->payment_method,
            'maya_payment_status' => $this->maya_payment_status,
            'dispatch_assignee' => $this->dispatch_assignee,
            'dispatch_eta_minutes' => $this->dispatch_eta_minutes,
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];

        if ($request->user() !== null && $request->user()->is_admin) {
            $row['user_id'] = $this->user_id;
            $row['channel'] = $this->channel;
            $row['pos_terminal_label'] = $this->pos_terminal_label;
            $row['payment_reference'] = $this->payment_reference;
            $row['paid_at'] = $this->paid_at?->toIso8601String();
            $row['maya_checkout_id'] = $this->maya_checkout_id;
            $row['maya_payment_id'] = $this->maya_payment_id;
            $row['receipt_sent_at'] = $this->receipt_sent_at?->toIso8601String();
            $row['notified_ready_at'] = $this->notified_ready_at?->toIso8601String();
            $row['notified_out_for_delivery_at'] = $this->notified_out_for_delivery_at?->toIso8601String();
            $row['admin_note'] = $this->admin_note;
            $row['refund_status'] = $this->refund_status;
            $row['refund_note'] = $this->refund_note;
            $row['refunded_amount'] = (string) ($this->refunded_amount ?? 0);
            $row['kitchen_started_at'] = $this->kitchen_started_at?->toIso8601String();
            $row['ready_at'] = $this->ready_at?->toIso8601String();
            $row['out_for_delivery_at'] = $this->out_for_delivery_at?->toIso8601String();
            $row['completed_at'] = $this->completed_at?->toIso8601String();
            $row['updated_at'] = $this->updated_at !== null ? $this->updated_at->toIso8601String() : null;
            $row['allowed_next_statuses'] = OrderStatusTransition::allowedTargetsForOrder($this->resource);
            $row['payment_events'] = $this->whenLoaded('paymentEvents', function () {
                return $this->paymentEvents->map(function ($event) {
                    return [
                        'id' => $event->id,
                        'source' => $event->source,
                        'provider' => $event->provider,
                        'provider_status' => $event->provider_status,
                        'provider_payment_id' => $event->provider_payment_id,
                        'created_at' => $event->created_at?->toIso8601String(),
                    ];
                })->values();
            });
        }

        return $row;
    }
}
