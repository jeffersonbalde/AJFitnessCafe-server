<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePosOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        $u = $this->user();

        return $u !== null && $u->is_admin && AdminPermissions::has((string) $u->role, 'pos.use');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pos_terminal_label' => ['nullable', 'string', 'max:120'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => ['nullable', 'string', 'max:64'],
            'customer_email' => ['nullable', 'email:rfc', 'max:120'],
            'fulfillment_type' => ['required', Rule::in(['pickup', 'delivery'])],
            'delivery_address' => ['nullable', 'string', 'max:500'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('fulfillment_type') === 'delivery') {
                $addr = trim((string) $this->input('delivery_address'));
                if ($addr === '') {
                    $validator->errors()->add('delivery_address', 'Delivery address is required for delivery orders.');
                }
            }
        });
    }
}

