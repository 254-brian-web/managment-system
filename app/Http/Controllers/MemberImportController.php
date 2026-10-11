<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadMemberCsvRequest;
use App\Models\ImportBatch;
use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\MemberCsvImportService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class MemberImportController extends Controller
{
    public function index(): View
    {
        Gate::authorize('import', Member::class);
        $query = ImportBatch::query();
        if (! auth()->user()->isAdministrator()) $query->where('uploaded_by', auth()->id());
        return view('members.import', ['batches' => $query->latest()->limit(20)->get()]);
    }

    public function store(UploadMemberCsvRequest $request, MemberCsvImportService $imports): RedirectResponse
    {
        $this->cleanupStagedBatches();
        $file = $request->file('csv');
        $path = $file->storeAs('imports', Str::uuid().'.csv', 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'The CSV could not be stored.');

        try {
            $inspection = $imports->inspect(Storage::disk('local')->path($path));
            $batch = DB::transaction(function () use ($request, $file, $path, $inspection): ImportBatch {
                $batch = $request->user()->importBatches()->create([
                    'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                    'total_rows' => $inspection['total'], 'valid_rows' => $inspection['valid'],
                    'duplicate_rows' => $inspection['duplicate'], 'invalid_rows' => $inspection['invalid'],
                    'status' => 'validated',
                    'summary' => ['csv_path' => $path, 'results' => $inspection['results']],
                ]);
                app(AuditLogger::class)->record($request, 'member.import_uploaded', $batch, [
                    'total_rows' => $inspection['total'], 'valid_rows' => $inspection['valid'],
                    'duplicate_rows' => $inspection['duplicate'], 'invalid_rows' => $inspection['invalid'],
                ]);

                return $batch;
            });
        } catch (Throwable $exception) {
            if (! Storage::disk('local')->delete($path)) {
                Log::error('Failed to remove a staged member CSV after import staging failed.');
            }

            throw $exception;
        }

        return redirect()->route('members.import.show', $batch)->with('status', 'CSV validated. Review the results before importing valid records.');
    }

    public function show(ImportBatch $batch): View
    {
        Gate::authorize('import', Member::class);
        $this->authorizeBatch($batch);
        return view('members.import-results', compact('batch'));
    }

    public function confirm(ImportBatch $batch, MemberCsvImportService $imports, QrCodeService $qrCodes, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('import', Member::class);
        $this->authorizeBatch($batch);
        abort_unless($batch->status === 'validated', 409, 'This import batch has already been processed.');
        $path = $batch->summary['csv_path'] ?? '';
        abort_unless(preg_match('/^imports\/[0-9a-f-]{36}\.csv$/i', $path) === 1 && Storage::disk('local')->exists($path), 404);
        $inspection = $imports->inspect(Storage::disk('local')->path($path));

        DB::transaction(function () use ($batch, $inspection, $qrCodes, $audit, $path): void {
            $imported = 0;
            foreach ($inspection['valid_rows'] as $row) {
                $member = request()->user()->registeredMembers()->create($row['data']);
                $member->forceFill(['import_batch_id' => $batch->id])->save();
                $qrCodes->ensureFor($member, request()->user());
                $audit->record(request(), 'member.created', $member, ['source' => 'csv_import', 'batch_id' => $batch->id, 'row' => $row['row']]);
                $imported++;
            }
            $batch->forceFill([
                'total_rows' => $inspection['total'], 'valid_rows' => $inspection['valid'],
                'duplicate_rows' => $inspection['duplicate'], 'invalid_rows' => $inspection['invalid'],
                'imported_rows' => $imported, 'status' => 'completed', 'completed_at' => now(),
                'summary' => ['csv_path' => $path, 'results' => $inspection['results']],
            ])->save();
            $audit->record(request(), 'member.import_completed', $batch, [
                'imported_rows' => $imported, 'duplicate_rows' => $inspection['duplicate'], 'invalid_rows' => $inspection['invalid'],
            ]);
        });

        if (! Storage::disk('local')->exists($path) || Storage::disk('local')->delete($path)) {
            $summary = $batch->summary ?? [];
            unset($summary['csv_path']);
            $batch->forceFill(['summary' => $summary])->save();
        } else {
            Log::warning('Completed member CSV import left a staged file that could not be removed.', ['batch_id' => $batch->id]);
        }
        return redirect()->route('members.import.show', $batch)->with('status', 'Valid records were imported. Review the final error report below.');
    }

    private function cleanupStagedBatches(): void
    {
        $expiredBefore = now()->subDays(30);
        ImportBatch::query()
            ->whereIn('status', ['validated', 'completed'])
            ->where('created_at', '<=', $expiredBefore)
            ->whereNotNull('summary->csv_path')
            ->get()
            ->each(function (ImportBatch $batch): void {
                $summary = $batch->summary ?? [];
                $path = $summary['csv_path'] ?? null;

                if (is_string($path) && preg_match('/^imports\/[0-9a-f-]{36}\.csv$/i', $path) === 1) {
                    $disk = Storage::disk('local');
                    if ($disk->exists($path) && ! $disk->delete($path)) {
                        Log::warning('Expired member CSV staged file could not be removed.', ['batch_id' => $batch->id]);
                        return;
                    }
                }

                unset($summary['csv_path']);
                $updates = ['summary' => $summary];
                if ($batch->status === 'validated') $updates['status'] = 'expired';
                $batch->forceFill($updates)->save();
            });
    }

    private function authorizeBatch(ImportBatch $batch): void
    {
        abort_unless(auth()->user()->isAdministrator() || $batch->uploaded_by === auth()->id(), 404);
    }
}
