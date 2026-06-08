<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAdminCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $u = $this->user();

        return $u !== null && $u->is_admin && AdminPermissions::has((string) $u->role, 'customers.update');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var \App\Models\User|null $customer */
        $customer = $this->route('user');

        return [
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($customer?->id)],
            'phone' => ['nullable', 'string', 'max:60'],
            'admin_customer_note' => ['nullable', 'string', 'max:5000'],
            'customer_tags' => ['nullable', 'array', 'max:20'],
            'customer_tags.*' => ['string', 'max:40'],
            'customer_segment' => ['nullable', 'string', 'max:64'],
            'email_verified' => ['sometimes', 'boolean'],
            'suspended' => ['sometimes', 'boolean'],
        ];
    }
}
