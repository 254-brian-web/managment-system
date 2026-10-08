<?php

namespace App\Http\Requests;

use App\Models\Member;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UploadMemberCsvRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('import', Member::class);
    }

    public function rules(): array
    {
        return ['csv' => [
            'required', 'file', 'max:10240',
            'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel',
            function ($attribute, $value, $fail): void {
                if (strtolower($value->getClientOriginalExtension()) !== 'csv') {
                    $fail('Upload a CSV file.');
                    return;
                }

                $contents = file_get_contents($value->getRealPath());
                if ($contents === false || str_contains($contents, "\0") || preg_match('//u', $contents) !== 1) {
                    $fail('The uploaded file must be a valid text CSV.');
                    return;
                }

                $contentStart = preg_replace('/^\xEF\xBB\xBF/', '', $contents);
                $scriptMarkup = preg_match('/<\?(?:php|=)|<script\b|<!doctype\s+html|<html\b/i', $contentStart) === 1;
                $executableHeader = preg_match('/^\s*(?:#!|(?:const|let|var|function|class)\s+[$\\w]+|(?:import|export)\s+|MZ)/im', $contentStart) === 1;
                if ($scriptMarkup || $executableHeader || str_starts_with($contentStart, "\x7fELF")) {
                    $fail('Executable or script content cannot be uploaded as a CSV.');
                }
            },
        ]];
    }
}
