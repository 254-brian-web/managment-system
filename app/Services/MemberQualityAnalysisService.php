<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use JsonException;
use Throwable;

class MemberQualityAnalysisService
{
    private const MAX_RECORDS = 5000;

    private const MAX_INPUT_BYTES = 1_048_576;

    private const MAX_OUTPUT_BYTES = 1_048_576;

    private const MAX_FINDINGS = self::MAX_RECORDS * 2;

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

        $records = $members->map(fn (Member $member): array => [
            'record_ref' => (int) $member->id,
            'national_id' => $member->national_id,
            'phone' => $member->phone,
        ])->all();

        try {
            $payload = json_encode(['version' => 1, 'records' => $records], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        } catch (JsonException $exception) {
            return $this->unavailable('input_encoding_failed', $exception);
        }

        if (strlen($payload) > self::MAX_INPUT_BYTES) {
            return $this->unavailable('input_limit_exceeded');
        }

        $python = trim((string) config('services.member_quality.python'));
        if ($python === '') {
            return $this->unavailable('interpreter_not_configured');
        }

        try {
            $result = Process::path(base_path())
                ->env($this->restrictedEnvironment())
                ->input($payload)
                ->timeout(5)
                ->run([$python, '-I', '-S', base_path('python/member_quality.py')]);
        } catch (Throwable $exception) {
            return $this->unavailable(
                $exception instanceof ProcessTimedOutException ? 'process_timed_out' : 'process_start_failed',
                $exception
            );
        }

        if ($result->failed()) {
            return $this->unavailable('process_failed');
        }

        $output = $result->output();
        if (strlen($output) > self::MAX_OUTPUT_BYTES) {
            return $this->unavailable('output_limit_exceeded');
        }

        try {
            $decoded = json_decode($output, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return $this->unavailable('invalid_json_output', $exception);
        }

        $validated = $this->validateResult($decoded, $members->keyBy('id'));
        if ($validated === null) {
            return $this->unavailable('invalid_result_schema');
        }

        return $validated;
    }

    private function validateResult(mixed $result, Collection $members): ?array
    {
        if (! is_array($result)
            || array_diff(array_keys($result), ['version', 'summary', 'findings']) !== []
            || count($result) !== 3
            || ($result['version'] ?? null) !== 1
            || ! is_array($result['summary'] ?? null)
            || ! is_array($result['findings'] ?? null)
            || ! array_is_list($result['findings'])) {
            return null;
        }

        $summary = $result['summary'];
        $summaryKeys = ['records_analyzed', 'finding_count', 'invalid_national_id_count', 'invalid_phone_count'];
        if (array_diff(array_keys($summary), $summaryKeys) !== [] || count($summary) !== count($summaryKeys)) {
            return null;
        }
        foreach ($summaryKeys as $key) {
            if (! is_int($summary[$key]) || $summary[$key] < 0) {
                return null;
            }
        }

        $findings = $result['findings'];
        if (count($findings) > self::MAX_FINDINGS
            || $summary['records_analyzed'] !== $members->count()
            || $summary['finding_count'] !== count($findings)) {
            return null;
        }

        $seen = [];
        $nationalIdCount = 0;
        $phoneCount = 0;
        $validatedFindings = [];
        foreach ($findings as $finding) {
            if (! is_array($finding)
                || array_diff(array_keys($finding), ['record_ref', 'field', 'code']) !== []
                || count($finding) !== 3
                || ! is_int($finding['record_ref'] ?? null)
                || ! is_string($finding['field'] ?? null)
                || ! is_string($finding['code'] ?? null)) {
                return null;
            }

            $field = $finding['field'];
            if (! array_key_exists($field, self::FINDING_CODES)
                || self::FINDING_CODES[$field] !== $finding['code']
                || ! $members->has($finding['record_ref'])) {
                return null;
            }

            $key = $finding['record_ref'].':'.$field;
            if (isset($seen[$key])) {
                return null;
            }
            $seen[$key] = true;

            if ($field === 'national_id') {
                $nationalIdCount++;
            } else {
                $phoneCount++;
            }

            $finding['member'] = $members->get($finding['record_ref']);
            $validatedFindings[] = $finding;
        }

        if ($summary['invalid_national_id_count'] !== $nationalIdCount
            || $summary['invalid_phone_count'] !== $phoneCount
            || $nationalIdCount + $phoneCount !== $summary['finding_count']) {
            return null;
        }

        return [
            'available' => true,
            'summary' => $summary,
            'findings' => $validatedFindings,
        ];
    }

    /** @return array<string, string|false> */
    private function restrictedEnvironment(): array
    {
        $current = getenv();
        $sources = [is_array($current) ? $current : [], $_ENV, $_SERVER];
        $environment = [];
        foreach ($sources as $source) {
            foreach (array_keys($source) as $name) {
                if (is_string($name)) {
                    $environment[$name] = false;
                }
            }
        }

        foreach (['PATH', 'SYSTEMROOT', 'WINDIR', 'TEMP', 'TMP', 'PATHEXT'] as $allowedName) {
            $value = false;
            $matchedName = null;
            foreach (array_keys($environment) as $existingName) {
                $matches = DIRECTORY_SEPARATOR === '\\'
                    ? strcasecmp($existingName, $allowedName) === 0
                    : $existingName === $allowedName;
                if ($matches) {
                    $matchedName = $existingName;
                    break;
                }
            }

            foreach ($sources as $source) {
                foreach ($source as $name => $candidate) {
                    $matches = DIRECTORY_SEPARATOR === '\\'
                        ? strcasecmp((string) $name, $allowedName) === 0
                        : $name === $allowedName;
                    if ($matches && is_string($candidate)) {
                        $value = $candidate;
                        break 2;
                    }
                }
            }

            if ($value !== false) {
                $environment[$matchedName ?? $allowedName] = $value;
            }
        }

        return $environment;
    }

    private function unavailable(string $reason, ?Throwable $exception = null): array
    {
        $context = ['reason' => $reason];
        if ($exception !== null) {
            $context['exception_type'] = class_basename($exception);
        }

        Log::warning('Member quality analysis is unavailable.', $context);

        return [
            'available' => false,
            'message' => 'Python data-quality analysis is currently unavailable. Existing member intelligence findings remain available.',
        ];
    }
}
