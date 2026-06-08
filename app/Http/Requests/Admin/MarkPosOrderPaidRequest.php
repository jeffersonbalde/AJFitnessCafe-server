<?php

namespace App\Http\Requests\Admin;

use App\Services\AdminPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MarkPosOrderPaidRequest extends FormRequest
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
            'payment_method' => ['required', 'string', Rule::in(['manual_card', 'manual_qr', 'cash'])],
            'payment_reference' => ['nullable', 'string', 'max:120'],
        ];
    }
}

