<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Check Membership Status - Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body class="auth-page">
    <main class="auth-wrap" data-member-qr-scanner data-verification-base="{{ url('/verify') }}">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="scanner-title">
            <div class="eyebrow">PUBLIC MEMBER CHECK</div>
            <h1 id="scanner-title">Check Membership Status</h1>
            <p class="muted">Scan the QR code on a Unity SACCO membership card. You will confirm the member details on the verification page.</p>

            <div class="scanner-frame">
                <video data-qr-video muted playsinline aria-label="Camera preview for scanning a membership QR code" hidden></video>
                <p data-qr-status role="status" aria-live="polite">Camera scanning is available on supported browsers over a secure connection.</p>
            </div>
            <div class="scanner-actions">
                <button class="button button-primary button-full" type="button" data-qr-start>Start camera</button>
                <button class="button button-secondary button-full" type="button" data-qr-stop hidden>Stop camera</button>
            </div>

            <form class="form-stack scanner-manual" data-qr-manual-form>
                <div class="field">
                    <label for="verification_code">Enter verification code or QR link</label>
                    <input id="verification_code" name="verification_code" type="text" autocomplete="off" spellcheck="false" aria-describedby="verification-code-help" required>
                    <small id="verification-code-help" class="field-help">Use the 64-character verification code or paste the link from your membership QR code.</small>
                </div>
                <p class="field-error" data-qr-error role="alert" hidden></p>
                <button class="button button-secondary button-full" type="submit">Open verification</button>
            </form>
            <p class="auth-footnote"><a href="{{ route('login') }}">Return to sign in</a></p>
        </section>
        <p class="auth-privacy">Membership details are shown only after the verification details are confirmed.</p>
    </main>
</body>
</html>
