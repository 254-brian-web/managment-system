<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class MemberIntelligenceService
{
    /** @return array{duplicate_member_count: int, incomplete_member_count: int, total_members: int} */
    public function summary(): array
    {
        $duplicateMemberIds = $this->duplicateMemberIds('member_number')
            ->merge($this->duplicateMemberIds('national_id'))
            ->unique();

        return [
            'duplicate_member_count' => $duplicateMemberIds->count(),
            'incomplete_member_count' => $this->incompleteMemberQuery()->count(),
            'total_members' => Member::query()->count(),
        ];
    }

    /** @return array{member_number_duplicates: Collection, national_id_duplicates: Collection, email_duplicates: Collection, phone_duplicates: Collection, possible_name_matches: Collection, incomplete_members: Collection, duplicate_member_count: int, duplicate_member_number_count: int, duplicate_national_id_count: int, email_duplicate_count: int, phone_duplicate_count: int, possible_name_match_count: int, incomplete_member_count: int, total_members: int} */
    public function report(): array
    {
        $memberNumberGroups = $this->duplicateGroups('member_number');
        $nationalIdGroups = $this->duplicateGroups('national_id');
        $comparisonMembers = Member::query()
            ->select(['id', 'member_number', 'full_name', 'phone', 'email'])
            ->orderBy('id')
            ->get();
        $emailGroups = $this->normalizedGroups($comparisonMembers, 'email', fn (string $value): ?string => $this->normalizeEmail($value));
        $phoneGroups = $this->normalizedGroups($comparisonMembers, 'phone', fn (string $value): ?string => $this->normalizePhone($value));
        $nameGroups = $this->normalizedGroups($comparisonMembers, 'full_name', fn (string $value): ?string => $this->normalizeName($value));
        $incompleteMembers = $this->incompleteMembers();

        $duplicateMemberIds = $memberNumberGroups->flatten(1)->pluck('id')
            ->merge($nationalIdGroups->flatten(1)->pluck('id'))
            ->unique();

        return [
            'member_number_duplicates' => $memberNumberGroups,
            'national_id_duplicates' => $nationalIdGroups,
            'email_duplicates' => $emailGroups,
            'phone_duplicates' => $phoneGroups,
            'possible_name_matches' => $nameGroups,
            'incomplete_members' => $incompleteMembers,
            'duplicate_member_count' => $duplicateMemberIds->count(),
            'duplicate_member_number_count' => $memberNumberGroups->flatten(1)->count(),
            'duplicate_national_id_count' => $nationalIdGroups->flatten(1)->count(),
            'email_duplicate_count' => $emailGroups->flatten(1)->count(),
            'phone_duplicate_count' => $phoneGroups->flatten(1)->count(),
            'possible_name_match_count' => $nameGroups->count(),
            'incomplete_member_count' => $incompleteMembers->count(),
            'total_members' => Member::count(),
        ];
    }

    /**
     * Grouping and equality are performed by the database so the configured
     * column collation remains the source of truth for unique-value equivalence.
     */
    private function duplicateGroups(string $field): Collection
    {
        if (! in_array($field, ['member_number', 'national_id'], true)) {
            throw new \InvalidArgumentException('Unsupported duplicate field.');
        }

        $normalizedValue = $this->sqlTrimExpression($field);
        $groups = DB::table('members')
            ->selectRaw("{$normalizedValue} AS normalized_value, COUNT(*) AS record_count")
            ->whereNotNull($field)
            ->whereRaw("{$normalizedValue} <> ''")
            ->groupByRaw($normalizedValue)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        return $groups->map(function (object $group) use ($field, $normalizedValue): Collection {
            return Member::query()
                ->select(['id', 'member_number', 'full_name', 'national_id', 'status'])
                ->whereNotNull($field)
                ->whereRaw("{$normalizedValue} = ?", [$group->normalized_value])
                ->orderBy('id')
                ->get();
        })->filter(fn (Collection $members): bool => $members->count() > 1)->values();
    }

    /** @return Collection<int, int> */
    private function duplicateMemberIds(string $field): Collection
    {
        if (! in_array($field, ['member_number', 'national_id'], true)) {
            throw new \InvalidArgumentException('Unsupported duplicate field.');
        }

        $normalizedValue = $this->sqlTrimExpression($field);
        $duplicateGroups = DB::table('members')
            ->selectRaw("{$normalizedValue} AS normalized_value")
            ->whereNotNull($field)
            ->whereRaw("{$normalizedValue} <> ''")
            ->groupByRaw($normalizedValue)
            ->havingRaw('COUNT(*) > 1');

        return DB::table('members as members')
            ->joinSub($duplicateGroups, 'duplicate_groups', function ($join) use ($normalizedValue): void {
                $join->on(DB::raw($normalizedValue), '=', 'duplicate_groups.normalized_value');
            })
            ->distinct()
            ->pluck('members.id');
    }

    /**
     * Required by registration validation: member number, full name,
     * national ID, phone, and membership date. Optional fields are excluded.
     */
    private function incompleteMembers(): Collection
    {
        return $this->incompleteMemberQuery()
            ->select(['id', 'member_number', 'full_name', 'national_id', 'phone', 'joined_at', 'status'])
            ->orderBy('id')
            ->get()
            ->map(function (Member $member): Member {
                $member->setAttribute('missing_fields', collect(['member_number', 'full_name', 'national_id', 'phone'])
                    ->filter(fn (string $field): bool => $this->isBlank((string) $member->getAttribute($field)))
                    ->when($member->joined_at === null, fn (Collection $fields): Collection => $fields->push('joined_at'))
                    ->values()
                    ->all());

                return $member;
            });
    }

    private function incompleteMemberQuery(): Builder
    {
        return Member::query()->where(function ($query): void {
            foreach (['member_number', 'full_name', 'national_id', 'phone'] as $field) {
                $normalizedValue = $this->sqlTrimExpression($field);
                $query->orWhereNull($field)->orWhereRaw("{$normalizedValue} = ''");
            }

            $query->orWhereNull('joined_at');
        });
    }

    /**
     * Contact and name comparisons use a single indexed-order pass over only the
     * fields needed for the report. Bucketing avoids pairwise database scans.
     * @param callable(string): (?string) $normalize
     * @return Collection<int, Collection<int, Member>>
     */
    private function normalizedGroups(Collection $members, string $field, callable $normalize): Collection
    {
        if (! in_array($field, ['email', 'phone', 'full_name'], true)) {
            throw new \InvalidArgumentException('Unsupported normalized match field.');
        }

        return $members
            ->groupBy(function (Member $member) use ($field, $normalize): ?string {
                return $normalize((string) $member->getAttribute($field));
            })
            ->reject(fn (Collection $members, mixed $key): bool => $key === null || $key === '' || $members->count() < 2)
            ->values();
    }

    private function normalizeEmail(string $value): ?string
    {
        $value = trim($value, " \t\n\r\0\x0B\x0C");

        return $value === '' ? null : mb_strtolower($value, 'UTF-8');
    }

    private function normalizePhone(string $value): ?string
    {
        $value = trim($value, " \t\n\r\0\x0B\x0C");
        if ($value === '') {
            return null;
        }

        // Normalize every accepted local or international Kenyan mobile format to local form.
        if (preg_match('/^(?:(?:\+?254)|0)[17]\d{8}$/', $value) === 1) {
            if (str_starts_with($value, '+254')) {
                $value = '0'.substr($value, 4);
            } elseif (str_starts_with($value, '254')) {
                $value = '0'.substr($value, 3);
            }

            return 'validated:'.$value;
        }

        // Invalid legacy values are only compared verbatim after outer whitespace is trimmed.
        return 'unvalidated:'.$value;
    }

    private function normalizeName(string $value): ?string
    {
        $value = trim($value, " \t\n\r\0\x0B\x0C");
        if ($this->isBlank($value)) {
            return null;
        }

        $value = preg_replace('/\s+/u', ' ', $value);
        if (! is_string($value) || $value === '') {
            return null;
        }

        return mb_strtolower($value, 'UTF-8');
    }

    private function isBlank(string $value): bool
    {
        return preg_match('/^\s*$/u', $value) === 1;
    }

    /**
     * Ignore surrounding spaces, tabs, and line breaks while leaving case
     * equivalence to the database collation for unique identifiers.
     */
    private function sqlTrimExpression(string $field): string
    {
        if (! in_array($field, ['member_number', 'national_id', 'full_name', 'phone'], true)) {
            throw new \InvalidArgumentException('Unsupported member field.');
        }

        return match (DB::connection()->getDriverName()) {
            // SQLite's second TRIM argument is a set of edge characters; internal text is untouched.
            'sqlite' => "TRIM({$field}, ' ' || CHAR(9) || CHAR(10) || CHAR(11) || CHAR(12) || CHAR(13))",
            'mysql', 'mariadb' => $this->mysqlBoundaryTrimExpression($field),
            'pgsql' => "BTRIM({$field}, ' ' || CHR(9) || CHR(10) || CHR(11) || CHR(12) || CHR(13))",
            default => throw new \LogicException('Member intelligence whitespace normalization is not implemented for this database driver.'),
        };
    }

    private function mysqlBoundaryTrimExpression(string $field): string
    {
        $version = (string) DB::connection()->getPdo()->getAttribute(\PDO::ATTR_SERVER_VERSION);
        $isMariaDb = str_contains(strtolower($version), 'mariadb');

        if ($isMariaDb && preg_match('/(\d+\.\d+\.\d+)-MariaDB/i', $version, $matches) === 1) {
            $version = $matches[1];
        } elseif (preg_match('/^(\d+\.\d+\.\d+)/', $version, $matches) === 1) {
            $version = $matches[1];
        }

        $minimumVersion = $isMariaDb ? '10.0.5' : '8.0.17';
        if (version_compare($version, $minimumVersion, '<')) {
            $requiredEngine = $isMariaDb ? 'MariaDB 10.0.5+' : 'MySQL 8.0.17+';
            throw new \LogicException("Boundary-only member normalization requires {$requiredEngine} to preserve column collation.");
        }

        // Use an explicit ASCII whitespace set; POSIX [:space:] omits vertical tab
        // and form feed in MySQL/MariaDB. The hex string keeps SQL mode escaping
        // from changing the regex and remains a nonbinary UTF-8 pattern.
        $boundaryWhitespacePattern = "_utf8mb4 X'5E5B20090A0B0C0D5D2B7C5B20090A0B0C0D5D2B24'";

        return "REGEXP_REPLACE({$field}, {$boundaryWhitespacePattern}, '')";
    }
}
