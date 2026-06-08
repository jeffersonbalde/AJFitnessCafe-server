<?php

namespace App\Http\Requests;

use App\Services\OrderStatusTransition;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAdminOrdersRequest extends FormRequest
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
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(OrderStatusTransition::filterableStatuses())],
            'payment_method' => ['nullable', 'string', 'max:60'],
            'maya_payment_status' => ['nullable', 'string', 'max:80'],
            'fulfillment_type' => ['nullable', 'string', Rule::in(['pickup', 'delivery'])],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ];
    }

    /**
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->filled('date_from') && $this->filled('date_to')) {
                if ($this->date('date_to') < $this->date('date_from')) {
                    $validator->errors()->add('date_to', 'The end date must be on or after the start date.');
                }
            }
        });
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
        if ($this->input('status') === 'all' || $this->input('status') === '') {
            $this->merge(['status' => null]);
        }
        foreach (['q', 'payment_method', 'maya_payment_status', 'fulfillment_type'] as $key) {
            $v = $this->input($key);
            if (is_string($v)) {
                $trim = trim($v);
                $this->merge([$key => $trim === '' ? null : $trim]);
            }
        }
        $uid = $this->input('user_id');
        if ($uid === '' || $uid === null) {
            $this->merge(['user_id' => null]);
        }
    }
}
