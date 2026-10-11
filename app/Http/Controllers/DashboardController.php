<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\AuditLog;
use App\Services\MemberIntelligenceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;

class DashboardController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        $user = request()->user()?->fresh();

        if ($user) {
            Auth::setUser($user);
        }

        if ($user?->status === 'pending') {
            return view('dashboard.pending');
        }

        if (! $user || ! $user->isApproved()) {
            Auth::logout();
            request()->session()->invalidate();
            request()->session()->regenerateToken();

            return redirect()->route('login')->with('status', 'This account cannot sign in. Contact an administrator.');
        }

        return redirect()->route($user->isAdministrator() ? 'admin.dashboard' : 'staff.dashboard');
    }

    public function admin(MemberIntelligenceService $intelligence): View
    {
        return $this->showDashboard(true, $intelligence);
    }

    public function staff(MemberIntelligenceService $intelligence): View
    {
        return $this->showDashboard(false, $intelligence);
    }

    private function showDashboard(bool $isAdmin, MemberIntelligenceService $intelligence): View
    {
        Gate::authorize('viewAny', Member::class);

        $summary = $intelligence->summary();
        $start = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $end = CarbonImmutable::now()->endOfMonth();
        $months = collect(range(0, 11))->map(fn (int $offset): CarbonImmutable => $start->addMonths($offset));
        $counts = $months->mapWithKeys(fn (CarbonImmutable $month): array => [$month->format('Y-m') => 0])->all();

        foreach (Member::query()
            ->select('created_at')
            ->whereBetween('created_at', [$start, $end])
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

        return view('dashboard.index', [
            'isAdmin' => $isAdmin,
            'totalMembers' => $summary['total_members'],
            'activeMembers' => Member::query()->where('status', 'active')->count(),
            'duplicateMembers' => $summary['duplicate_member_count'],
            'incompleteMembers' => $summary['incomplete_member_count'],
            'registrationsByMonth' => $registrationsByMonth,
            'chartMax' => max(1, ...array_column($registrationsByMonth, 'count')),
            'recentAuditEvents' => AuditLog::query()->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->limit(5)->get(),
        ]);
    }
}
