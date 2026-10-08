<?php

namespace App\Services;

use App\Models\Member;
use App\Models\QrCode as MemberQrCode;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use RuntimeException;

class QrCodeService
{
    public function ensureFor(Member $member, ?User $generator = null): MemberQrCode
    {
        $token = $this->tokenFor($member);
        $hash = hash('sha256', $token);
        $qr = $member->qrCode()->first();

        if ($qr) {
            if (! hash_equals($qr->token_hash, $hash)) {
                throw new RuntimeException('The member QR token cannot be reproduced.');
            }
            return $qr;
        }

        return $member->qrCode()->create([
            'token_hash' => $hash,
            'generated_at' => now(),
            'generated_by' => $generator?->id,
        ]);
    }

    public function svgFor(Member $member): string
    {
        $qr = $member->qrCode;
        if (! $qr || $qr->revoked_at) {
            throw new RuntimeException('No active QR code exists for this member.');
        }

        $token = $this->tokenFor($member);
        if (! hash_equals($qr->token_hash, hash('sha256', $token))) {
            throw new RuntimeException('The member QR token cannot be reproduced.');
        }

        $writer = new Writer(new ImageRenderer(new RendererStyle(280, 4), new SvgImageBackEnd()));
        return $writer->writeString('UNITY_SACCO_MEMBER_V1:'.$token);
    }

    private function tokenFor(Member $member): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new RuntimeException('APP_KEY must be configured before member QR codes can be generated.');
        }
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            if ($decoded !== false) $key = $decoded;
        }

        return hash_hmac('sha256', 'unity-sacco-member:'.$member->getKey(), $key);
    }
}
