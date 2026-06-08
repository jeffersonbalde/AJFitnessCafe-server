<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $email = strtolower(trim((string) $value));
                    $user = User::query()->where('email', $email)->first();
                    if ($user && $user->hasVerifiedEmail()) {
                        $fail('The email has already been taken.');
                    }
                    if ($user && $user->is_admin) {
                        $fail('This email is not available for registration.');
                    }
                },
            ],
            'phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ];
    }
}
