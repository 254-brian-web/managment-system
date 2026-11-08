<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\AuditLogger;
use App\Services\QrCodeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Carbon\CarbonImmutable;
use RuntimeException;

class MemberCardController extends Controller
{
    public function show(Member $member): Response
    {
        Gate::authorize('view', $member);
        return $this->cardPage($member, false);
    }

    public function publicShow(Request $request, Member $member, QrCodeService $qrCodes): Response
    {
        $this->authorizePublicCardRequest($request, $member);
        $expiresAt = CarbonImmutable::createFromTimestamp((int) $request->query('expires'), config('app.timezone'));
        $downloadUrl = URL::temporarySignedRoute('public.membership.card.download', $expiresAt, ['member' => $member]);

        return $this->cardPage($member, true, $downloadUrl, 'data:image/svg+xml;base64,'.base64_encode($qrCodes->svgFor($member)));
    }

    public function download(Request $request, Member $member, QrCodeService $qrCodes, AuditLogger $audit): Response
    {
        Gate::authorize('view', $member);
        return $this->downloadCard($request, $member, $qrCodes, $audit);
    }

    public function publicDownload(Request $request, Member $member, QrCodeService $qrCodes, AuditLogger $audit): Response
    {
        $this->authorizePublicCardRequest($request, $member);
        return $this->downloadCard($request, $member, $qrCodes, $audit);
    }

    private function downloadCard(Request $request, Member $member, QrCodeService $qrCodes, AuditLogger $audit): Response
    {
        $member->loadMissing('qrCode');

        if (! $member->qrCode || $member->qrCode->revoked_at !== null) {
            abort(404);
        }

        $qrSvg = $qrCodes->svgFor($member);
        if (! preg_match('/\A<\?xml\b[^?]*\?>\s*<svg\b[^>]*>(.*)<\/svg>\s*\z/s', $qrSvg, $qrMatches)) {
            throw new RuntimeException('The generated member QR code is not valid SVG.');
        }

        $nameLines = $this->nameLines($member->full_name);
        $longestLine = max(array_map(fn (string $line): int => mb_strlen($line, 'UTF-8'), $nameLines));
        $nameFontSize = max(12, min(34, (int) floor(450 / max(1, $longestLine))));
        $nameStartY = max(174, 270 - ((count($nameLines) - 1) * 12));

        $svg = view('members.card-svg', [
            'member' => $member,
            'qrMarkup' => $qrMatches[1],
            'nameLines' => $nameLines,
            'nameFontSize' => $nameFontSize,
            'nameStartY' => $nameStartY,
        ])->render();
        $audit->record($request, 'member.card_downloaded', $member);

        return response($svg, 200, $this->privateHeaders() + [
            'Content-Type' => 'image/svg+xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="unity-sacco-membership-card.svg"',
        ]);
    }

    private function cardPage(Member $member, bool $publicAccess, ?string $downloadUrl = null, ?string $qrImageUrl = null): Response
    {
        $member->loadMissing('qrCode');
        $hasActiveQr = $member->qrCode !== null && $member->qrCode->revoked_at === null;

        return response()->view($publicAccess ? 'members.public-card' : 'members.card', [
            'member' => $member,
            'hasActiveQr' => $hasActiveQr,
            'publicAccess' => $publicAccess,
            'downloadUrl' => $downloadUrl,
            'qrImageUrl' => $qrImageUrl,
        ], 200, $this->privateHeaders());
    }

    private function authorizePublicCardRequest(Request $request, Member $member): void
    {
        abort_unless($request->hasValidSignature(), 403);
        abort_unless($member->qrCodes()->whereNull('revoked_at')->exists(), 404);
        $member->loadMissing('qrCode');
        abort_unless($member->qrCode !== null && $member->qrCode->revoked_at === null, 404);
    }

    /** @return list<string> */
    private function nameLines(?string $name): array
    {
        $name ??= '';
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $name) ?? '';
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [''];

        foreach ($words as $word) {
            $chunks = mb_strlen($word, 'UTF-8') > 30
                ? mb_str_split($word, 30, 'UTF-8')
                : [$word];

            foreach ($chunks as $chunk) {
                $last = array_key_last($lines);
                $candidate = $lines[$last] === '' ? $chunk : $lines[$last].' '.$chunk;
                if (mb_strlen($candidate, 'UTF-8') > 30) {
                    $lines[] = $chunk;
                } else {
                    $lines[$last] = $candidate;
                }
            }
        }

        $lines = array_values(array_filter($lines, fn (string $line): bool => $line !== ''));

        return $lines === [] ? ['Name unavailable'] : $lines;
    }

    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
