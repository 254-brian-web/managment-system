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
        DB::transaction(function () use ($document, $member, $audit): void {
            $audit->record(request(), 'member.document_deleted', $member, ['document_id' => $document->id]);
            $document->delete();
        });
        if (Storage::disk('local')->exists($path) && ! Storage::disk('local')->delete($path)) {
            Log::error('A deleted member document could not be removed from private storage.', [
                'member_id' => $member->id,
                'document_id' => $document->id,
            ]);

            return back()->with('error', 'The document record was removed, but its private file could not be deleted. Contact an administrator.');
        }

        return back()->with('status', 'Document removed.');
    }

    private function isSafePath(Member $member, Document $document): bool
    {
        return preg_match('/^members\\/'.preg_quote((string) $member->id, '/').'\\/documents\\/[0-9a-f-]{36}\\.(pdf|jpg|jpeg|png)$/i', $document->storage_path) === 1;
    }
}
