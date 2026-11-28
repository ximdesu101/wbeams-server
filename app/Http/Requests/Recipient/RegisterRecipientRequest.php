<?php

namespace App\Http\Requests\Recipient;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRecipientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        $this->merge([
            'contact_number' => preg_replace('/\D+/', '', (string) ($this->contact_number ?? '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'id_number' => ['required', 'string'],
            'first_name' => ['required', 'string'],
            'last_name' => ['required', 'string'],
            'contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'email' => ['required', 'email', 'unique:recipients,email'],
            'email_code' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::default()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Contact number must be 11 digits (e.g. 09171234567).',
        ];
    }
}
