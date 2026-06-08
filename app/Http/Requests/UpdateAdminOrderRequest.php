<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Services\OrderStatusTransition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_admin;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::in(OrderStatusTransition::allKnownStatuses())],
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $status = $this->input('status');
        if (is_string($status) && $status !== '') {
            $this->merge(['status' => strtolower(trim($status))]);
        }
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->filled('status') && ! array_key_exists('admin_note', $this->all())) {
                $validator->errors()->add('status', 'Provide a status change and/or admin note.');

                return;
            }

            if (! $this->filled('status')) {
                return;
            }

            /** @var Order|null $order */
            $order = $this->route('order');
            if (! $order instanceof Order) {
                return;
            }

            OrderStatusTransition::assertCanTransition(
                $order,
                (string) $this->input('status'),
            );
        });
    }
}
