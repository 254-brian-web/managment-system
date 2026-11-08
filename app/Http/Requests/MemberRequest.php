<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class MemberRequest extends FormRequest
{
    abstract protected function memberForUniqueCheck(): ?Member;

    protected function memberRules(): array
    {
        $member = $this->memberForUniqueCheck();

        return [
            'member_number' => ['required', 'string', 'max:32', Rule::unique('members', 'member_number')->ignore($member)],
            'full_name' => ['required', 'string', 'max:255'],
            'national_id' => ['required', 'string', 'regex:/^\d{7,8}$/', Rule::unique('members', 'national_id')->ignore($member)],
            'phone' => ['required', 'string', 'regex:/^(?:(?:\+?254)|0)[17]\d{8}$/', 'max:13'],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            'date_of_birth' => [
                'required',
                'date',
                'after_or_equal:1900-01-01',
                'before_or_equal:today',
                'before_or_equal:'.today(config('app.timezone'))->subYears(18)->toDateString(),
            ],
            'gender' => ['nullable', 'string', 'max:20'],
            'residence' => ['nullable', 'string', 'max:255'],
            'joined_at' => ['required', 'date', 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'national_id.regex' => 'Enter a Kenyan national ID containing 7 or 8 digits.',
            'national_id.unique' => 'A member with this national ID already exists.',
            'member_number.unique' => 'This member number is already in use.',
            'phone.regex' => 'Enter a Kenyan mobile number, for example 0712345678, 0112345678, +254712345678, or 254112345678.',
            'date_of_birth.after_or_equal' => 'The date of birth cannot be earlier than 1 January 1900.',
            'date_of_birth.before_or_equal' => 'Member must be 18 years old or above.',
            'joined_at.before_or_equal' => 'The membership date cannot be in the future.',
        ];
    }
}
