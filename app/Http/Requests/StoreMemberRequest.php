<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Support\Facades\Gate;

class StoreMemberRequest extends MemberRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Member::class);
    }

    public function rules(): array
    {
        return $this->memberRules() + [
            'status' => ['required', 'in:active,inactive'],
        ];
    }

    protected function memberForUniqueCheck(): ?Member
    {
        return null;
    }
}
