<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Check Membership Status - Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-wrap">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="membership-qr-title">
            <div class="eyebrow">PUBLIC MEMBER CHECK</div>
            <h1 id="membership-qr-title">Check Membership Status</h1>
            <p class="muted">Scan this QR code to open the secure membership verification form.</p>
            <div class="qr-card">
                <img src="data:image/svg+xml;base64,{{ $qrData }}" alt="QR code linking to the Unity SACCO membership verification form">
            </div>
            <p class="auth-footnote"><a href="{{ $verificationUrl }}">Open the membership verification form</a></p>
            <p class="auth-footnote"><a href="{{ route('login') }}">Return to sign in</a></p>
        </section>
        <p class="auth-privacy">Member details are shown only after the member number and national ID are confirmed.</p>
    </main>
</body>
</html>
