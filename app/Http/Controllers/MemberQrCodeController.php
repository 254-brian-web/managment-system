<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class MemberQrCodeController extends Controller
{
    public function generate(Member $member, QrCodeService $qrCodes, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('view', $member);
        $created = ! $member->qrCode()->exists();
        $qrCodes->ensureFor($member, auth()->user());
        if ($created) $audit->record(request(), 'member.qr_generated', $member);
        return back()->with('status', 'Member QR code is ready.');
    }

    public function show(Member $member, QrCodeService $qrCodes): Response
    {
        Gate::authorize('view', $member);
        return response($qrCodes->svgFor($member), 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
