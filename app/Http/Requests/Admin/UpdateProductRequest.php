<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('variants') && is_string($this->input('variants'))) {
            $decoded = json_decode($this->input('variants'), true);
            $this->merge(['variants' => is_array($decoded) ? $decoded : []]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $productId = $this->route('product')?->id;

        return [
            'category_id' => ['nullable', 'exists:categories,id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            'is_active' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
            'variants' => ['sometimes', 'array', 'min:1'],
            'variants.*.id' => [
                'sometimes',
                'integer',
                Rule::exists('product_variants', 'id')->where(
                    fn ($q) => $q->where('product_id', $productId),
                ),
            ],
            'variants.*.label' => ['required_with:variants', 'string', 'max:120'],
            'variants.*.price' => ['required_with:variants', 'numeric', 'min:0', 'max:99999999'],
            'variants.*.sku' => ['nullable', 'string', 'max:100'],
            'variants.*.sort_order' => ['sometimes', 'integer', 'min:0'],
            'variants.*.is_active' => ['sometimes', 'boolean'],
            'variants.*.track_stock' => ['sometimes', 'boolean'],
            'variants.*.stock_on_hand' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'variants.*.low_stock_threshold' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
