<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAdminCustomersRequest extends FormRequest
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
            'tag' => ['nullable', 'string', 'max:40'],
            'segment' => ['nullable', 'string', 'max:64'],
            'suspended' => ['nullable', 'string', Rule::in(['all', 'active', 'suspended'])],
            'has_orders' => ['nullable', 'string', Rule::in(['all', 'yes', 'no'])],
            'last_order_from' => ['nullable', 'date'],
            'last_order_to' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['q', 'tag', 'segment'] as $key) {
            $v = $this->input($key);
            if (is_string($v)) {
                $t = trim($v);
                $this->merge([$key => $t === '' ? null : $t]);
            }
        }
        $s = $this->input('suspended');
        if (! is_string($s) || $s === '') {
            $this->merge(['suspended' => 'all']);
        }
        $h = $this->input('has_orders');
        if (! is_string($h) || $h === '') {
            $this->merge(['has_orders' => 'all']);
        }
    }

    /**
     * @return void
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->filled('last_order_from') && $this->filled('last_order_to')) {
                if ($this->date('last_order_to') < $this->date('last_order_from')) {
                    $validator->errors()->add('last_order_to', 'The end date must be on or after the start date.');
                }
            }
        });
    }
}
