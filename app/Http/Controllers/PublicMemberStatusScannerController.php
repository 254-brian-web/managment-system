<?php

namespace App\Http\Controllers;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\View\View;

class PublicMemberStatusScannerController extends Controller
{
    public function __invoke(): View
    {
        $verificationUrl = route('membership.status.form');
        $writer = new Writer(new ImageRenderer(new RendererStyle(320, 4), new SvgImageBackEnd()));
        $qrCode = $writer->writeString($verificationUrl);

        return view('verification.qr', [
            'qrData' => base64_encode($qrCode),
            'verificationUrl' => $verificationUrl,
        ]);
    }
}
