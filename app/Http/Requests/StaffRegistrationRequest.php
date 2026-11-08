<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffRegistrationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'regex:/^(?:(?:\\+?254)|0)[17]\\d{8}$/', 'max:13'],
            'password' => ['required', 'string', 'min:10', 'confirmed', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a Kenyan mobile number, for example 0712345678, 0112345678, +254712345678, or 254112345678.'];
    }
}
