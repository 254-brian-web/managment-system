<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\MemberReportsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function index(Request $request, MemberReportsService $reports): View
    {
        Gate::authorize('viewReports', Member::class);
        [$from, $to, $filters] = $this->validatedPeriod($request);

        return view('reports.index', [
            ...$reports->dashboard(),
            'registrationHistory' => $reports->registrationHistoryQuery($from, $to)->paginate(15)->withQueryString(),
            'filters' => $filters,
            'reportPeriod' => $this->periodLabel($filters),
            'generatedAt' => CarbonImmutable::now(config('app.timezone'))->format('d M Y H:i T'),
        ]);
    }

    public function export(Request $request, MemberReportsService $reports): StreamedResponse
    {
        Gate::authorize('viewReports', Member::class);
        [$from, $to, $filters] = $this->validatedPeriod($request);
        $summary = $reports->dashboard();
        $history = $reports->registrationHistoryQuery($from, $to);
        $period = $this->periodLabel($filters);
        $generatedAt = CarbonImmutable::now(config('app.timezone'))->format('Y-m-d H:i:s T');

        return response()->streamDownload(function () use ($summary, $history, $period, $generatedAt): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            fputcsv($output, ['Unity SACCO Membership Reports'], ',', '"', '');
            fputcsv($output, ['Generated at', $generatedAt], ',', '"', '');
            fputcsv($output, ['Reporting period', $period], ',', '"', '');
            fputcsv($output, [], ',', '"', '');
            fputcsv($output, ['Summary', 'Members'], ',', '"', '');
            fputcsv($output, ['Total registered members', $summary['totalMembers']], ',', '"', '');
            fputcsv($output, ['Active members', $summary['activeMembers']], ',', '"', '');
            fputcsv($output, ['Inactive members', $summary['inactiveMembers']], ',', '"', '');
            fputcsv($output, ['Registered this month', $summary['registeredThisMonth']], ',', '"', '');
            fputcsv($output, [], ',', '"', '');
            fputcsv($output, ['Monthly registrations', 'Members'], ',', '"', '');
            foreach ($summary['registrationsByMonth'] as $month) {
                fputcsv($output, [$month['title'], $month['count']], ',', '"', '');
            }
            fputcsv($output, [], ',', '"', '');
            fputcsv($output, ['Gender distribution', 'Members'], ',', '"', '');
            foreach ($summary['genderDistribution'] as $gender => $count) {
                fputcsv($output, [$this->spreadsheetSafeValue($gender), $count], ',', '"', '');
            }
            fputcsv($output, [], ',', '"', '');
            fputcsv($output, ['Registration history'], ',', '"', '');
            fputcsv($output, ['Member Number', 'Member Name', 'Registered At', 'Membership Date', 'Gender', 'Status'], ',', '"', '');

            foreach ($history->cursor() as $member) {
                fputcsv($output, array_map([$this, 'spreadsheetSafeValue'], [
                    $member->member_number,
                    $member->full_name,
                    $member->created_at?->timezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                    $member->joined_at?->format('Y-m-d'),
                    $member->gender,
                    $member->status,
                ]), ',', '"', '');
            }

            fclose($output);
        }, 'unity-sacco-reports-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array{0: ?CarbonImmutable, 1: ?CarbonImmutable, 2: array{from_date?: string, to_date?: string}} */
    private function validatedPeriod(Request $request): array
    {
        $filters = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:from_date'],
        ]);
        $timezone = config('app.timezone');

        return [
            isset($filters['from_date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['from_date'], $timezone) : null,
            isset($filters['to_date']) ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['to_date'], $timezone) : null,
            $filters,
        ];
    }

    /** @param array{from_date?: string, to_date?: string} $filters */
    private function periodLabel(array $filters): string
    {
        if (! isset($filters['from_date']) && ! isset($filters['to_date'])) {
            return 'All registration dates';
        }

        return ($filters['from_date'] ?? 'Beginning') .' to '. ($filters['to_date'] ?? 'Today');
    }

    private function spreadsheetSafeValue(mixed $value): string
    {
        $value = $value === null ? '' : (string) $value;
        $hasFormulaPrefix = preg_match('/\A[\s\p{Z}\p{C}]*[=+\-@]/u', $value) === 1
            || preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1;

        return $hasFormulaPrefix ? "'".$value : $value;
    }
}
