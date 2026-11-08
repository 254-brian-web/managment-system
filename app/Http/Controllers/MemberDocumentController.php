<?php

namespace App\Http\Controllers;

use App\Http\Requests\UploadMemberDocumentRequest;
use App\Models\Document;
use App\Models\Member;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class MemberDocumentController extends Controller
{
    public function store(UploadMemberDocumentRequest $request, Member $member, AuditLogger $audit): RedirectResponse
    {
        $file = $request->file('document');
        $extension = strtolower($file->extension());
        $path = $file->storeAs("members/{$member->id}/documents", Str::uuid().'.'.$extension, 'local');
        abort_unless(is_string($path) && $path !== '', 500, 'The document could not be stored.');
        $originalName = preg_replace('/[\\x00-\\x1F\\x7F]/u', '', basename(str_replace(chr(92), '/', $file->getClientOriginalName()))) ?: 'document.'.$extension;
        try {
            DB::transaction(function () use ($request, $member, $audit, $file, $path, $originalName): void {
                $document = $member->documents()->create([
                    'uploaded_by' => $request->user()->id,
                    'original_name' => mb_substr($originalName, 0, 255),
                    'storage_path' => $path,
                    'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                    'size_bytes' => $file->getSize(),
                    'category' => $request->validated('category'),
                ]);
                $audit->record($request, 'member.document_uploaded', $member, [
                    'document_id' => $document->id,
                    'category' => $document->category,
                    'size_bytes' => $document->size_bytes,
                ]);
            });
        } catch (Throwable $exception) {
            if (! Storage::disk('local')->delete($path)) {
                Log::error('Failed to remove a staged member document after its database write failed.', ['member_id' => $member->id]);
            }
            throw $exception;
        }

        return back()->with('status', 'Document uploaded securely.');
    }

    public function download(Request $request, Member $member, Document $document, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('viewDocument', $member);
        abort_unless($document->member_id === $member->id && $this->isSafePath($member, $document), 404);
        abort_unless(Storage::disk('local')->exists($document->storage_path), 404);
        $audit->record($request, 'member.document_downloaded', $member, ['document_id' => $document->id]);

        return Storage::disk('local')->download($document->storage_path, $document->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function preview(Member $member, Document $document): BinaryFileResponse
    {
        Gate::authorize('viewDocument', $member);
        abort_unless($document->member_id === $member->id && $this->isSafePath($member, $document), 404);

        $extension = strtolower(pathinfo($document->storage_path, PATHINFO_EXTENSION));
        $mimeType = match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => abort(404),
        };
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->storage_path), 404);

        return response()->file($disk->path($document->storage_path), [
            'Content-Type' => $mimeType,
            'Content-Disposition' => 'inline',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Member $member, Document $document, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('deleteDocument', $member);
        abort_unless($document->member_id === $member->id && $this->isSafePath($member, $document), 404);

        $path = $document->storage_path;
        $disk = Storage::disk('local');
        $quarantinePath = null;
        try {
            // Missing files are safe to clean up at the database level. Existing
            // files are moved within their member directory before the row changes.
            if ($disk->exists($path)) {
                $quarantinePath = dirname($path).'/.'.Str::uuid().'.delete-quarantine';
                if ($disk->exists($quarantinePath)) {
                    throw new \RuntimeException('A quarantine destination already exists.');
                }
                if (! $disk->move($path, $quarantinePath) || $disk->exists($path) || ! $disk->exists($quarantinePath)) {
                    $restored = $this->restoreQuarantinedFile($disk, $path, $quarantinePath);
                    $this->logQuarantineFailure($member, $document, $quarantinePath, 'The storage disk refused to quarantine the file.', ! $restored);

                    return back()->with('error', 'The document file could not be safely prepared for deletion. Its record was retained. Please try again or contact an administrator.');
                }
            }
        } catch (Throwable $exception) {
            $restored = $quarantinePath === null || $this->restoreQuarantinedFile($disk, $path, $quarantinePath);
            $this->logQuarantineFailure($member, $document, $quarantinePath, $exception->getMessage(), ! $restored);

            return back()->with('error', 'The document file could not be safely prepared for deletion. Its record was retained. Please try again or contact an administrator.');
        }

        try {
            DB::transaction(function () use ($document, $member, $audit): void {
                $audit->record(request(), 'member.document_deleted', $member, ['document_id' => $document->id]);
                if (! $document->delete()) {
                    throw new \RuntimeException('The member document record could not be deleted.');
                }
            });
        } catch (Throwable $exception) {
            if ($quarantinePath !== null && ! $this->restoreQuarantinedFile($disk, $path, $quarantinePath)) {
                $this->logQuarantineFailure($member, $document, $quarantinePath, 'Database deletion failed and the original file could not be restored.', true);
            }

            throw $exception;
        }

        if ($quarantinePath !== null) {
            try {
                if (! $disk->delete($quarantinePath)) {
                    $this->logQuarantineFailure($member, $document, $quarantinePath, 'The database record was removed, but the quarantined file could not be permanently deleted.', false);

                    return back()->with('error', 'The document record was removed, but its quarantined file could not be cleaned up. Please contact an administrator.');
                }
            } catch (Throwable $exception) {
                $this->logQuarantineFailure($member, $document, $quarantinePath, $exception->getMessage(), false);

                return back()->with('error', 'The document record was removed, but its quarantined file could not be cleaned up. Please contact an administrator.');
            }
        }

        return back()->with('status', 'Document removed.');
    }

    private function restoreQuarantinedFile($disk, string $originalPath, string $quarantinePath): bool
    {
        try {
            if (! $disk->exists($quarantinePath)) {
                return $disk->exists($originalPath);
            }
            if ($disk->exists($originalPath)) {
                return false;
            }

            if (! $disk->move($quarantinePath, $originalPath)) {
                return false;
            }

            return $disk->exists($originalPath) && ! $disk->exists($quarantinePath);
        } catch (Throwable) {
            return false;
        }
    }

    private function logQuarantineFailure(Member $member, Document $document, ?string $quarantinePath, string $reason, bool $critical): void
    {
        $context = [
            'member_id' => $member->id,
            'document_id' => $document->id,
            'quarantine_path' => $quarantinePath,
            'reason' => $reason,
        ];
        if ($critical) {
            Log::critical('A member document quarantine operation requires recovery.', $context);

            return;
        }

        Log::error('A member document quarantine operation failed.', $context);
    }

    private function isSafePath(Member $member, Document $document): bool
    {
        return preg_match('/^members\\/'.preg_quote((string) $member->id, '/').'\\/documents\\/[0-9a-f-]{36}\\.(pdf|jpg|jpeg|png)$/i', $document->storage_path) === 1;
    }
}
