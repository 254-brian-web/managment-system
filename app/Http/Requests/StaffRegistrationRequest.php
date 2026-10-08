<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StaffRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'regex:/^(?:\\+254|0)[17]\\d{8}$/', 'max:13'],
            'password' => ['required', 'string', 'min:10', 'confirmed', 'max:200'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a Kenyan mobile number, for example 0712345678, 0112345678, or +254712345678.'];
    }
}
