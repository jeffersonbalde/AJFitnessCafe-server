<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\ProductVariant */
class ProductVariantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'label' => $this->label,
            'sku' => $this->sku,
            'price' => (string) $this->price,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
            'track_stock' => (bool) $this->track_stock,
            'stock_on_hand' => (int) $this->stock_on_hand,
            'low_stock_threshold' => (int) $this->low_stock_threshold,
        ];
    }
}
