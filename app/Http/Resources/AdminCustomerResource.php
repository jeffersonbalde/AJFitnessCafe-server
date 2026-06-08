<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin \App\Models\User */
class AdminCustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ordersCount = (int) ($this->resource->orders_count ?? 0);
        $lifetime = $this->resource->orders_lifetime_total;
        $lifetimeStr = $lifetime === null ? '0.00' : number_format((float) $lifetime, 2, '.', '');
        $tags = $this->customer_tags;
        if (! is_array($tags)) {
            $tags = [];
        }

        $lastOrderRaw = $this->resource->last_order_at ?? null;
        $lastOrderAt = null;
        if ($lastOrderRaw !== null && $lastOrderRaw !== '') {
            $lastOrderAt = Carbon::parse($lastOrderRaw)->toIso8601String();
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'orders_count' => $ordersCount,
            'orders_total_ex_cancelled' => $lifetimeStr,
            'last_order_at' => $lastOrderAt,
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'is_suspended' => $this->suspended_at !== null,
            'admin_customer_note' => $this->admin_customer_note,
            'customer_tags' => array_values($tags),
            'customer_segment' => $this->customer_segment,
            'signed_up_with_google' => (bool) $this->signed_up_with_google,
        ];
    }
}
