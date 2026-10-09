<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="856" height="540" viewBox="0 0 856 540" role="img" aria-labelledby="card-title card-description">
    <title id="card-title">Unity SACCO membership card for {{ $member->full_name ?: 'Name unavailable' }}</title>
    <desc id="card-description">Member number {{ $member->member_number }}. Status {{ ucfirst($member->status) }}. Scan the QR code for verification.</desc>
    <defs>
        <linearGradient id="card-background" x1="0" y1="0" x2="1" y2="1">
            <stop offset="0%" stop-color="#176b45" />
            <stop offset="100%" stop-color="#104b33" />
        </linearGradient>
    </defs>
    <rect x="8" y="8" width="840" height="524" rx="30" fill="url(#card-background)" />
    <circle cx="720" cy="85" r="160" fill="#ffffff" opacity="0.06" />
    <text x="72" y="94" fill="#ffffff" font-family="Arial, sans-serif" font-size="22" font-weight="700" letter-spacing="3">UNITY SACCO</text>
    @foreach($nameLines as $index => $line)
        <text x="72" y="{{ $nameStartY + ($index * 24) }}" fill="#ffffff" font-family="Arial, sans-serif" font-size="{{ $nameFontSize }}" font-weight="700">{{ $line }}</text>
    @endforeach
    <text x="72" y="418" fill="#cde2d5" font-family="Arial, sans-serif" font-size="15" letter-spacing="2">MEMBER NUMBER</text>
    <text x="72" y="456" fill="#ffffff" font-family="Arial, sans-serif" font-size="27" font-weight="700">{{ $member->member_number }}</text>
    <text x="72" y="494" fill="#cde2d5" font-family="Arial, sans-serif" font-size="15" letter-spacing="2">STATUS</text>
    <text x="170" y="494" fill="#ffffff" font-family="Arial, sans-serif" font-size="19" font-weight="700">{{ ucfirst($member->status) }}</text>
    <rect x="565" y="145" width="230" height="230" rx="8" fill="#ffffff" />
    <image href="data:image/svg+xml;base64,{{ $qrData }}" xlink:href="data:image/svg+xml;base64,{{ $qrData }}" x="570" y="150" width="220" height="220" preserveAspectRatio="xMidYMid meet" />
</svg>
