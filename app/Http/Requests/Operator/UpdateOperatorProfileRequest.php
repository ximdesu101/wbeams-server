<?php

namespace App\Http\Requests\Operator;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOperatorProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('operator') !== null;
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
        $operatorId = $this->user('operator')?->id;

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'contact_number' => [
                'required',
                'string',
                'regex:/^09\d{9}$/',
                Rule::unique('operators', 'contact_number')->ignore($operatorId),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('operators', 'email')->ignore($operatorId),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_number.regex' => 'Contact number must be 11 digits (e.g. 09171234567).',
            'contact_number.unique' => 'This contact number is already registered.',
            'email.unique' => 'This email is already registered.',
            'photo.image' => 'The photo must be an image.',
            'photo.mimes' => 'The photo must be a JPG, PNG, or WebP file.',
            'photo.max' => 'The photo must not be larger than 2 MB.',
        ];
    }
}
