<?php

namespace App\Services;

use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class MemberReportsService
{
    /** @return array{totalMembers: int, activeMembers: int, inactiveMembers: int, registeredThisMonth: int, registrationsByMonth: list<array{label: string, title: string, count: int}>, genderDistribution: array<string, int>} */
    public function dashboard(): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $monthStart = $now->startOfMonth();
        $nextMonth = $monthStart->addMonth();
        $trendStart = $monthStart->subMonths(11);
        $months = collect(range(0, 11))
            ->map(fn (int $offset): CarbonImmutable => $trendStart->addMonths($offset));
        $counts = $months->mapWithKeys(fn (CarbonImmutable $month): array => [$month->format('Y-m') => 0])->all();

        foreach (Member::query()
            ->select('created_at')
            ->where('created_at', '>=', $trendStart)
            ->where('created_at', '<', $nextMonth)
            ->orderBy('created_at')
            ->cursor() as $member) {
            $month = CarbonImmutable::parse($member->created_at)->format('Y-m');
            if (array_key_exists($month, $counts)) {
                $counts[$month]++;
            }
        }

        $registrationsByMonth = $months->map(fn (CarbonImmutable $month): array => [
            'label' => $month->format('M'),
            'title' => $month->format('F Y'),
            'count' => $counts[$month->format('Y-m')],
        ])->all();

        $genderDistribution = [];
        foreach (Member::query()
            ->select(['gender'])
            ->selectRaw('COUNT(*) AS aggregate_count')
            ->groupBy('gender')
            ->orderBy('gender')
            ->get() as $group) {
            $label = trim((string) $group->gender);
            if ($label === '') {
                $label = 'Not specified';
            }
            $genderDistribution[$label] = ($genderDistribution[$label] ?? 0) + (int) $group->aggregate_count;
        }
        ksort($genderDistribution, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'totalMembers' => Member::query()->count(),
            'activeMembers' => Member::query()->where('status', 'active')->count(),
            'inactiveMembers' => Member::query()->where('status', 'inactive')->count(),
            'registeredThisMonth' => Member::query()
                ->where('created_at', '>=', $monthStart)
                ->where('created_at', '<', $nextMonth)
                ->count(),
            'registrationsByMonth' => $registrationsByMonth,
            'genderDistribution' => $genderDistribution,
        ];
    }

    public function registrationHistoryQuery(?CarbonImmutable $from, ?CarbonImmutable $to): Builder
    {
        return Member::query()
            ->select(['id', 'member_number', 'full_name', 'gender', 'joined_at', 'status', 'created_at'])
            ->when($from, fn (Builder $query) => $query->where('created_at', '>=', $from->startOfDay()))
            ->when($to, fn (Builder $query) => $query->where('created_at', '<', $to->addDay()->startOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
