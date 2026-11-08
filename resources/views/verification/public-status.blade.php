<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Membership Verification - Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-wrap auth-wrap-wide">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card public-status-card" aria-labelledby="public-status-title">
            @if(($result ?? null) === 'success')
                <div class="eyebrow">VERIFIED MEMBERSHIP</div>
                <h1 id="public-status-title">Membership verified</h1>
                <div class="public-status-result" role="status" aria-label="Membership verification result">
                    <p>Membership status: <span class="public-status-badge status-{{ $membershipStatus }}">{{ $membershipStatus === 'unavailable' ? 'Unavailable' : ucfirst($membershipStatus) }}</span></p>
                    <p>Full name: <strong>{{ $memberName }}</strong></p>
                    <p>Member number: <strong>{{ $memberNumber }}</strong></p>
                    <p>Membership date: <strong>{{ $membershipDate ?? 'Unavailable' }}</strong></p>
                    <div class="public-card-actions" aria-label="Membership card actions">
                        <a class="button button-primary" href="{{ $cardViewUrl }}">View Membership Card</a>
                        <a class="button button-secondary" href="{{ $cardDownloadUrl }}">Download Membership Card</a>
                    </div>
                </div>
                <p class="auth-footnote"><a href="{{ route('membership.status.form') }}">Verify another membership</a></p>
            @else
                <div class="eyebrow">PUBLIC MEMBER CHECK</div>
                <h1 id="public-status-title">Verify membership</h1>
                <p class="muted">Enter the member number and national ID associated with the membership.</p>

                @if(($result ?? null) === 'failure')
                    <p class="public-status-error" role="alert">We could not verify these details. Check them and try again.</p>
                @endif

                <form method="POST" action="{{ route('membership.status.submit') }}" class="form-stack">
                    @csrf
                    <div class="field">
                        <label for="member_number">Member number</label>
                        <input id="member_number" name="member_number" type="text" maxlength="32" autocomplete="off" required aria-invalid="{{ ($validationErrors ?? $errors)->has('member_number') ? 'true' : 'false' }}" aria-describedby="member-number-error">
                        @if(($validationErrors ?? $errors)->has('member_number'))<p class="field-error" id="member-number-error">{{ ($validationErrors ?? $errors)->first('member_number') }}</p>@endif
                    </div>
                    <div class="field">
                        <label for="national_id">National ID</label>
                        <input id="national_id" name="national_id" type="text" inputmode="numeric" maxlength="8" autocomplete="off" required aria-invalid="{{ ($validationErrors ?? $errors)->has('national_id') ? 'true' : 'false' }}" aria-describedby="national-id-error">
                        @if(($validationErrors ?? $errors)->has('national_id'))<p class="field-error" id="national-id-error">{{ ($validationErrors ?? $errors)->first('national_id') }}</p>@endif
                    </div>
                    <button class="button button-primary button-full" type="submit">Check status</button>
                </form>
            @endif
            <p class="auth-footnote"><a href="{{ route('membership.scanner') }}">Back to QR code</a></p>
        </section>
    </main>
</body>
</html>
