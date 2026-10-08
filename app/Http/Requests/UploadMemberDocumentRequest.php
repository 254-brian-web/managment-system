<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UploadMemberDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $member = $this->route('member');
        return $member instanceof Member && Gate::allows('uploadDocument', $member);
    }

    public function rules(): array
    {
        return [
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'category' => ['nullable', 'string', 'in:identity,application,photo,other'],
        ];
    }
}
