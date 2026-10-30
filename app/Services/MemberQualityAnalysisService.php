<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Support\Facades\Log;

class MemberQualityAnalysisService
{
    private const MAX_RECORDS = 5000;

    private const NATIONAL_ID_PATTERN = '/\A[0-9]{7,8}\z/';

    private const PHONE_PATTERN = '/\A(?:\+254|0)[17][0-9]{8}\z/';

    /** Python's str.strip() whitespace set, retained for legacy-value handling. */
    private const WHITESPACE_ONLY_PATTERN = '/\A[\x{0009}-\x{000D}\x{001C}-\x{0020}\x{0085}\x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}]*\z/u';

    private const FINDING_CODES = [
        'national_id' => 'invalid_national_id_format',
        'phone' => 'invalid_phone_format',
    ];

    /** @return array{available: bool, message?: string, summary?: array, findings?: array} */
    public function analyze(): array
    {
        $members = Member::query()
            ->select(['id', 'national_id', 'phone'])
            ->orderBy('id')
            ->limit(self::MAX_RECORDS + 1)
            ->get();

        if ($members->count() > self::MAX_RECORDS) {
            return $this->unavailable('record_limit_exceeded');
        }

        $findings = [];
        $invalidNationalIdCount = 0;
        $invalidPhoneCount = 0;

        foreach ($members as $member) {
            foreach (self::FINDING_CODES as $field => $code) {
                $value = $member->getAttribute($field);
                if ($value === null || (is_string($value) && $this->isWhitespaceOnly($value))) {
                    continue;
                }

                $pattern = $field === 'national_id'
                    ? self::NATIONAL_ID_PATTERN
                    : self::PHONE_PATTERN;

                if (! is_string($value) || preg_match($pattern, $value) !== 1) {
                    $findings[] = [
                        'record_ref' => (int) $member->id,
                        'field' => $field,
                        'code' => $code,
                        'member' => $member,
                    ];

                    if ($field === 'national_id') {
                        $invalidNationalIdCount++;
                    } else {
                        $invalidPhoneCount++;
                    }
                }
            }
        }

        return [
            'available' => true,
            'summary' => [
                'records_analyzed' => $members->count(),
                'finding_count' => count($findings),
                'invalid_national_id_count' => $invalidNationalIdCount,
                'invalid_phone_count' => $invalidPhoneCount,
            ],
            'findings' => $findings,
        ];
    }

    private function isWhitespaceOnly(string $value): bool
    {
        return preg_match(self::WHITESPACE_ONLY_PATTERN, $value) === 1;
    }

    private function unavailable(string $reason): array
    {
        Log::warning('Member quality analysis is unavailable.', ['reason' => $reason]);

        return [
            'available' => false,
            'message' => 'Additional format checks are unavailable because the member register exceeds the 5,000-member limit. Existing member intelligence findings remain available.',
        ];
    }
}
