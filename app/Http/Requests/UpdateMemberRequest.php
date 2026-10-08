<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Support\Facades\Gate;

class UpdateMemberRequest extends MemberRequest
{
    public function authorize(): bool
    {
        $member = $this->route('member');

        return $member instanceof Member && Gate::allows('update', $member);
    }

    public function rules(): array
    {
        return $this->memberRules();
    }

    protected function memberForUniqueCheck(): ?Member
    {
        $member = $this->route('member');

        return $member instanceof Member ? $member : null;
    }
}
