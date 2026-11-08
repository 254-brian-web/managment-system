<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\QrCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

class MemberQrCodeController extends Controller
{
    public function generate(Member $member, QrCodeService $qrCodes, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('generateQrCode', $member);

        DB::transaction(function () use ($member, $qrCodes, $audit): void {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $existingQr = $lockedMember->qrCode()->first();
            if ($existingQr?->revoked_at) {
                abort(409, 'A revoked QR code cannot be reactivated.');
            }

            $created = $existingQr === null;
            $qrCodes->ensureFor($lockedMember, auth()->user());
            if ($created) $audit->record(request(), 'member.qr_generated', $lockedMember);

        });

        return back()->with('status', 'Member QR code is ready.');
    }

    public function replace(Member $member, QrCodeService $qrCodes, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('generateQrCode', $member);

        $result = DB::transaction(function () use ($member, $qrCodes, $audit): string {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $latestQr = $lockedMember->qrCode()->first();

            if (! $latestQr) {
                return 'missing';
            }
            if (! $latestQr->revoked_at) {
                return 'active';
            }

            $qrCodes->replaceRevokedFor($lockedMember, auth()->user());
            $audit->record(request(), 'member.qr_replaced', $lockedMember);

            return 'replaced';
        });

        return match ($result) {
            'replaced' => redirect()->route('members.show', $member)->with('status', 'A new membership QR code was generated.'),
            'active' => redirect()->route('members.show', $member)->with('status', 'An active membership QR code already exists.'),
            default => redirect()->route('members.show', $member)->with('error', 'No revoked membership QR code exists to replace.'),
        };
    }

    public function show(Member $member, QrCodeService $qrCodes): Response
    {
        Gate::authorize('view', $member);

        $svg = preg_replace('/<\?xml\b[^?]*\?>/i', '', $qrCodes->svgFor($member));
        if (! is_string($svg)) {
            throw new RuntimeException('The generated member QR code could not be prepared.');
        }
        $svg = ltrim($svg, "\xEF\xBB\xBF \t\n\r\0\x0B");
        if (! str_starts_with($svg, '<svg')) {
            throw new RuntimeException('The generated member QR code is not valid SVG.');
        }

        return response($svg, 200, [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function revoke(Member $member, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('revokeQrCode', $member);

        $result = DB::transaction(function () use ($member, $audit): string {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $qrCode = $lockedMember->qrCode()->lockForUpdate()->first();

            if (! $qrCode) {
                return 'missing';
            }

            if ($qrCode->revoked_at) {
                return 'already_revoked';
            }

            $qrCode->revoked_at = now();
            $qrCode->save();
            $audit->record(request(), 'member.qr_revoked', $member);

            return 'revoked';
        });

        return match ($result) {
            'revoked' => redirect()->route('members.show', $member)->with('status', 'Membership QR code revoked successfully.'),
            'already_revoked' => redirect()->route('members.show', $member)->with('status', 'Membership QR code was already revoked.'),
            default => redirect()->route('members.show', $member)->with('error', 'No membership QR code exists to revoke.'),
        };
    }
}
