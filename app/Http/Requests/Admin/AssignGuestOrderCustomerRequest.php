<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminPermissions;
use Illuminate\Foundation\Http\FormRequest;

class AssignGuestOrderCustomerRequest extends FormRequest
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
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'confirm_email_mismatch' => ['sometimes', 'boolean'],
        ];
    }
}
