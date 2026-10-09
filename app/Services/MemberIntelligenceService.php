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

    /** @return array{member_number_duplicates: Collection, national_id_duplicates: Collection, incomplete_members: Collection, duplicate_member_count: int, duplicate_member_number_count: int, duplicate_national_id_count: int, incomplete_member_count: int, total_members: int} */
    public function report(): array
    {
        $memberNumberGroups = $this->duplicateGroups('member_number');
        $nationalIdGroups = $this->duplicateGroups('national_id');
        $incompleteMembers = $this->incompleteMembers();

        $duplicateMemberIds = $memberNumberGroups->flatten(1)->pluck('id')
            ->merge($nationalIdGroups->flatten(1)->pluck('id'))
            ->unique();

        return [
            'member_number_duplicates' => $memberNumberGroups,
            'national_id_duplicates' => $nationalIdGroups,
            'incomplete_members' => $incompleteMembers,
            'duplicate_member_count' => $duplicateMemberIds->count(),
            'duplicate_member_number_count' => $memberNumberGroups->flatten(1)->count(),
            'duplicate_national_id_count' => $nationalIdGroups->flatten(1)->count(),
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

        $groups = DB::table('members')
            ->selectRaw("TRIM({$field}) AS normalized_value, COUNT(*) AS record_count")
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->groupByRaw("TRIM({$field})")
            ->havingRaw('COUNT(*) > 1')
            ->get();

        return $groups->map(function (object $group) use ($field): Collection {
            return Member::query()
                ->select(['id', 'member_number', 'full_name', 'national_id', 'status'])
                ->whereNotNull($field)
                ->whereRaw("TRIM({$field}) = ?", [$group->normalized_value])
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

        $duplicateGroups = DB::table('members')
            ->selectRaw("TRIM({$field}) AS normalized_value")
            ->whereNotNull($field)
            ->whereRaw("TRIM({$field}) <> ''")
            ->groupByRaw("TRIM({$field})")
            ->havingRaw('COUNT(*) > 1');

        return DB::table('members as members')
            ->joinSub($duplicateGroups, 'duplicate_groups', function ($join) use ($field): void {
                $join->on(DB::raw("TRIM(members.{$field})"), '=', 'duplicate_groups.normalized_value');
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
                    ->filter(fn (string $field): bool => trim((string) $member->getAttribute($field)) === '')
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
                $query->orWhereNull($field)->orWhereRaw("TRIM({$field}) = ''");
            }

            $query->orWhereNull('joined_at');
        });
    }
}
