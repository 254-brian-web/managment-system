<?php

namespace App\Services;

use App\Models\Member;
use App\Models\QrCode as MemberQrCode;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class QrCodeService
{
    public function ensureFor(Member $member, ?User $generator = null): MemberQrCode
    {
        return DB::transaction(function () use ($member, $generator): MemberQrCode {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $qr = $lockedMember->qrCode()->first();

            if ($qr) {
                if ($qr->revoked_at) {
                    throw new RuntimeException('A revoked QR code cannot be reactivated.');
                }
                $this->tokenForQr($lockedMember, $qr);

                return $qr;
            }

            return $lockedMember->qrCodes()->create([
                'token_hash' => hash('sha256', $this->tokenFor($lockedMember)),
                'generated_at' => now(),
                'generated_by' => $generator?->id,
            ]);
        });
    }

    public function replaceRevokedFor(Member $member, ?User $generator = null): MemberQrCode
    {
        return DB::transaction(function () use ($member, $generator): MemberQrCode {
            $lockedMember = Member::query()->whereKey($member->getKey())->lockForUpdate()->firstOrFail();
            $latestQr = $lockedMember->qrCode()->first();

            if (! $latestQr || ! $latestQr->revoked_at) {
                throw new RuntimeException('A replacement can only be issued after the current QR code is revoked.');
            }

            $replacement = $lockedMember->qrCodes()->create([
                // Replaced with the derived hash before this transaction commits.
                'token_hash' => hash('sha256', random_bytes(32)),
                'generated_at' => now(),
                'generated_by' => $generator?->id,
            ]);
            $replacement->token_hash = hash('sha256', $this->replacementTokenFor($lockedMember, $replacement));
            $replacement->save();

            return $replacement;
        });
    }

    public function svgFor(Member $member): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(280, 4), new SvgImageBackEnd()));
        return $writer->writeString($this->verificationUrlFor($member));
    }

    public function verificationUrlFor(Member $member): string
    {
        $qr = $member->qrCode;
        if (! $qr || $qr->revoked_at) {
            throw new RuntimeException('No active QR code exists for this member.');
        }

        $token = $this->tokenForQr($member, $qr);

        $applicationUrl = rtrim((string) config('app.url'), '/');
        $applicationScheme = parse_url($applicationUrl, PHP_URL_SCHEME);
        if (filter_var($applicationUrl, FILTER_VALIDATE_URL) === false
            || ! in_array($applicationScheme, ['http', 'https'], true)) {
            throw new RuntimeException('A valid application URL must be configured before QR codes can be generated.');
        }

        $verificationPath = route('verification.show', ['token' => $token], false);

        return $applicationUrl.'/'.ltrim($verificationPath, '/');
    }

    private function tokenFor(Member $member): string
    {
        return hash_hmac('sha256', 'unity-sacco-member:'.$member->getKey(), $this->applicationKey());
    }

    private function replacementTokenFor(Member $member, MemberQrCode $qr): string
    {
        return hash_hmac(
            'sha256',
            'unity-sacco-member:'.$member->getKey().':replacement:'.$qr->getKey(),
            $this->applicationKey()
        );
    }

    private function tokenForQr(Member $member, MemberQrCode $qr): string
    {
        $legacyToken = $this->tokenFor($member);
        if (hash_equals($qr->token_hash, hash('sha256', $legacyToken))) {
            return $legacyToken;
        }

        $replacementToken = $this->replacementTokenFor($member, $qr);
        if (hash_equals($qr->token_hash, hash('sha256', $replacementToken))) {
            return $replacementToken;
        }

        throw new RuntimeException('The member QR token cannot be reproduced.');
    }

    private function applicationKey(): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('APP_KEY must be configured before member QR codes can be generated.');
        }
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false) $key = $decoded;
        }

        return $key;
    }
}
