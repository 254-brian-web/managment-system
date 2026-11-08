<?php

namespace App\Http\Controllers;

use App\Models\DuplicateFlag;
use App\Models\Member;
use App\Services\MemberIntelligenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DuplicateReviewController extends Controller
{
    private const MATCH_REPORTS = [
        'member_number' => 'member_number_duplicates',
        'national_id' => 'national_id_duplicates',
        'email' => 'email_duplicates',
        'phone' => 'phone_duplicates',
        'full_name' => 'possible_name_matches',
    ];

    public function index(MemberIntelligenceService $intelligence): View
    {
        Gate::authorize('viewIntelligence', Member::class);

        $matches = $this->currentMatches($intelligence->report());
        $memberIds = collect($matches)->flatMap(fn (array $match): array => [
            $match['memberOne']->id,
            $match['memberTwo']->id,
        ])->unique()->all();
        $matchTypes = collect($matches)->pluck('matchType')->unique()->all();

        $reviews = DuplicateFlag::query()
            ->with('resolver:id,name')
            ->whereIn('member_one_id', $memberIds)
            ->whereIn('member_two_id', $memberIds)
            ->whereIn('match_type', $matchTypes)
            ->get()
            ->keyBy(fn (DuplicateFlag $flag): string => $this->pairKey(
                $flag->match_type,
                (int) $flag->member_one_id,
                (int) $flag->member_two_id
            ));

        foreach ($matches as &$match) {
            $match['review'] = $reviews->get($match['key']);
        }
        unset($match);

        return view('members.duplicate-review', ['matches' => $matches]);
    }

    public function markReviewed(
        Request $request,
        int $memberOne,
        int $memberTwo,
        string $matchType,
        MemberIntelligenceService $intelligence
    ): RedirectResponse {
        Gate::authorize('viewIntelligence', Member::class);

        abort_unless(array_key_exists($matchType, self::MATCH_REPORTS), 404);
        abort_if($memberOne === $memberTwo, 404);

        $firstId = min($memberOne, $memberTwo);
        $secondId = max($memberOne, $memberTwo);
        $pairKey = $this->pairKey($matchType, $firstId, $secondId);
        $isCurrentMatch = collect($this->currentMatches($intelligence->report()))
            ->contains(fn (array $match): bool => $match['key'] === $pairKey);

        abort_unless($isCurrentMatch, 404);

        DuplicateFlag::query()->updateOrCreate(
            [
                'member_one_id' => $firstId,
                'member_two_id' => $secondId,
                'match_type' => $matchType,
            ],
            [
                'status' => 'reviewed',
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]
        );

        return redirect()->route('members.duplicate-review.index')->with('status', 'Duplicate match marked as reviewed.');
    }

    /** @return list<array{key: string, matchType: string, memberOne: Member, memberTwo: Member, review?: DuplicateFlag|null}> */
    private function currentMatches(array $report): array
    {
        $matches = [];

        foreach (self::MATCH_REPORTS as $matchType => $reportKey) {
            foreach ($report[$reportKey] as $group) {
                $members = $group->values();
                for ($left = 0; $left < $members->count(); $left++) {
                    for ($right = $left + 1; $right < $members->count(); $right++) {
                        $memberOne = $members[$left];
                        $memberTwo = $members[$right];

                        if ((int) $memberOne->id > (int) $memberTwo->id) {
                            [$memberOne, $memberTwo] = [$memberTwo, $memberOne];
                        }

                        $key = $this->pairKey($matchType, (int) $memberOne->id, (int) $memberTwo->id);
                        $matches[$key] = [
                            'key' => $key,
                            'matchType' => $matchType,
                            'memberOne' => $memberOne,
                            'memberTwo' => $memberTwo,
                        ];
                    }
                }
            }
        }

        return array_values($matches);
    }

    private function pairKey(string $matchType, int $memberOne, int $memberTwo): string
    {
        return $matchType.':'.min($memberOne, $memberTwo).':'.max($memberOne, $memberTwo);
    }
}
