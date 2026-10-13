<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\MemberIntelligenceService;
use App\Services\MemberQualityAnalysisService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\View\View;

class MemberIntelligenceController extends Controller
{
    public function __invoke(MemberIntelligenceService $intelligence, MemberQualityAnalysisService $qualityAnalysis): View
    {
        Gate::authorize('viewIntelligence', Member::class);

        return view('members.intelligence', [
            ...$intelligence->report(),
            'qualityAnalysis' => $qualityAnalysis->analyze(),
        ]);
    }

    public function export(Request $request, MemberIntelligenceService $intelligence, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('viewIntelligence', Member::class);
        $audit->record($request, 'member.intelligence_exported');

        $report = $intelligence->report();
        $findings = [
            'Duplicate member number' => $report['member_number_duplicates'],
            'Duplicate national ID' => $report['national_id_duplicates'],
            'Shared email address' => $report['email_duplicates'],
            'Shared phone number' => $report['phone_duplicates'],
            'Possible name match' => $report['possible_name_matches'],
            'Incomplete record' => collect([$report['incomplete_members']]),
        ];

        return response()->streamDownload(function () use ($findings): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                return;
            }

            fputcsv($output, [
                'Finding', 'Member Number', 'Member Name', 'National ID (masked)', 'Missing Required Fields',
            ], ',', '"', '');

            foreach ($findings as $finding => $groups) {
                foreach ($groups as $members) {
                    foreach ($members as $member) {
                        $showsNationalId = in_array($finding, [
                            'Duplicate member number', 'Duplicate national ID', 'Incomplete record',
                        ], true);
                        $nationalId = $showsNationalId ? (string) ($member->national_id ?? '') : '';
                        $missingFields = $finding === 'Incomplete record'
                            ? collect($member->missing_fields)->map(fn (string $field): string => str($field)->replace('_', ' ')->title())->join(', ')
                            : '';

                        fputcsv($output, array_map([$this, 'spreadsheetSafeValue'], [
                            $finding,
                            $member->member_number ?: 'Missing',
                            $member->full_name ?: 'Name missing',
                            $nationalId === '' ? 'Missing' : '••••'.substr($nationalId, -2),
                            $missingFields,
                        ]), ',', '"', '');
                    }
                }
            }

            fclose($output);
        }, 'member-intelligence-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function spreadsheetSafeValue(mixed $value): string
    {
        $value = $value === null ? '' : (string) $value;
        $hasFormulaPrefix = preg_match('/\A[\s\p{Z}\p{C}]*[=+\-@]/u', $value) === 1
            || preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1;

        return $hasFormulaPrefix ? "'".$value : $value;
    }
}
