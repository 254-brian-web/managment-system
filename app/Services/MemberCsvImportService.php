<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class MemberCsvImportService
{
    public const HEADERS = ['member_number', 'full_name', 'national_id', 'phone', 'email', 'date_of_birth', 'gender', 'residence', 'joined_at', 'status'];
    private const REQUIRED = ['member_number', 'full_name', 'national_id', 'phone', 'joined_at'];

    /** @return array{total:int, valid:int, duplicate:int, invalid:int, results:array, valid_rows:array} */
    public function inspect(string $absolutePath): array
    {
        $handle = fopen($absolutePath, 'rb');
        if ($handle === false) return $this->headerError();

        try {
            $header = fgetcsv($handle, null, ',', '"', '');
            if (! is_array($header)) return $this->headerError();
            if (isset($header[0])) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($value) => strtolower(trim((string) $value)), $header);
            if (count($header) !== count(array_unique($header)) || array_diff(self::REQUIRED, $header) !== [] || array_diff($header, self::HEADERS) !== []) {
                return $this->headerError();
            }

            $seenNumbers = [];
            $seenIds = [];
            $results = [];
            $validRows = [];
            $line = 1;
            $total = $valid = $duplicate = $invalid = 0;
            while (($values = fgetcsv($handle, null, ',', '"', '')) !== false) {
                $line++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) continue;
                $total++;
                if ($total > 5000) {
                    return ['total' => $total, 'valid' => 0, 'duplicate' => 0, 'invalid' => 1,
                        'results' => [['row' => $line, 'status' => 'invalid', 'errors' => ['CSV exceeds the 5,000 row limit; no rows may be imported.']]],
                        'valid_rows' => []];
                }
                if (count($values) !== count($header)) {
                    $results[] = ['row' => $line, 'status' => 'invalid', 'errors' => ['Column count does not match the header.']];
                    $invalid++;
                    continue;
                }
                $data = array_combine($header, array_map(fn ($value) => trim((string) $value), $values));
                $data = array_intersect_key($data, array_flip(self::HEADERS));
                foreach ($data as $key => $value) {
                    if ($value === '') $data[$key] = null;
                }
                if (empty($data['status'])) $data['status'] = 'active';
                $validator = Validator::make($data, [
                    'member_number' => ['required', 'string', 'max:32'],
                    'full_name' => ['required', 'string', 'max:255'],
                    'national_id' => ['required', 'regex:/^\d{7,8}$/'],
                    'phone' => ['required', 'regex:/^(?:(?:\+?254)|0)[17]\d{8}$/', 'max:13'],
                    'email' => ['nullable', 'email:rfc', 'max:255'],
                    'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
                    'gender' => ['nullable', 'string', 'max:20'],
                    'residence' => ['nullable', 'string', 'max:255'],
                    'joined_at' => ['required', 'date', 'before_or_equal:today'],
                    'status' => ['required', 'in:active,inactive'],
                ]);
                if ($validator->fails()) {
                    $results[] = ['row' => $line, 'status' => 'invalid', 'errors' => array_values($validator->errors()->all())];
                    $invalid++;
                    continue;
                }

                $memberNumber = $data['member_number'];
                $nationalId = $data['national_id'];
                $duplicateErrors = [];
                if (isset($seenNumbers[$memberNumber]) || DB::table('members')->where('member_number', $memberNumber)->exists()) $duplicateErrors[] = 'Member number already exists (in this file or register).';
                if (isset($seenIds[$nationalId]) || DB::table('members')->where('national_id', $nationalId)->exists()) $duplicateErrors[] = 'National ID already exists (in this file or register).';
                $seenNumbers[$memberNumber] = true;
                $seenIds[$nationalId] = true;
                if ($duplicateErrors !== []) {
                    $results[] = ['row' => $line, 'status' => 'duplicate', 'errors' => $duplicateErrors];
                    $duplicate++;
                    continue;
                }
                $results[] = ['row' => $line, 'status' => 'valid', 'errors' => []];
                $validRows[] = ['row' => $line, 'data' => $data];
                $valid++;
            }

            return ['total' => $total, 'valid' => $valid, 'duplicate' => $duplicate, 'invalid' => $invalid,
                'results' => $results, 'valid_rows' => $validRows];
        } finally {
            fclose($handle);
        }
    }

    private function headerError(): array
    {
        return ['total' => 0, 'valid' => 0, 'duplicate' => 0, 'invalid' => 1, 'results' => [['row' => 1, 'status' => 'invalid', 'errors' => ['CSV must include the required headers: '.implode(', ', self::REQUIRED).'.']]], 'valid_rows' => []];
    }
}
