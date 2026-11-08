<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Membership Verification - Unity SACCO</title>
    <style>
        :root { color-scheme: light; font-family: Inter, "Segoe UI", Arial, sans-serif; color: #1f2933; background: #f4f7f5; }
        * { box-sizing: border-box; }
        body { display: grid; min-height: 100vh; margin: 0; place-items: center; padding: 20px; }
        main { width: min(100%, 450px); padding: 30px; border: 1px solid #dce4de; border-radius: 12px; background: #fff; box-shadow: 0 14px 38px #163b2412; }
        .brand { margin: 0 0 25px; color: #104b33; font-size: 13px; font-weight: 750; letter-spacing: .08em; text-transform: uppercase; }
        h1 { margin: 0 0 8px; font-size: clamp(22px, 6vw, 27px); line-height: 1.25; }
        .intro { margin: 0 0 22px; color: #667085; font-size: 14px; line-height: 1.5; }
        .field { margin-bottom: 16px; }
        label { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 650; }
        input { width: 100%; min-height: 46px; padding: 11px 12px; border: 1px solid #c9d4cc; border-radius: 6px; color: #1f2933; background: #fff; font: inherit; }
        input:focus { border-color: #176b45; outline: 3px solid #176b451c; }
        input[aria-invalid="true"] { border-color: #b42318; }
        .field-error { margin: 5px 0 0; color: #b42318; font-size: 12px; }
        button { display: inline-flex; width: 100%; min-height: 46px; align-items: center; justify-content: center; margin-top: 4px; padding: 11px 16px; border: 0; border-radius: 6px; color: #fff; background: #176b45; cursor: pointer; font: inherit; font-weight: 700; }
        button:hover { background: #104b33; }
        button:focus-visible { outline: 3px solid #68a886; outline-offset: 2px; }
        .notice { margin: 0 0 18px; padding: 13px 14px; border: 1px solid #f0c2be; border-radius: 6px; color: #8d211a; background: #fff2f1; font-size: 13px; line-height: 1.5; }
        .result { padding: 16px; border: 1px solid #b5ddc5; border-radius: 8px; color: #104b33; background: #edf8f1; }
        .result h2 { margin: 0 0 12px; font-size: 17px; }
        .result p { margin: 7px 0; font-size: 14px; }
        .result strong { color: #1f2933; }
        .status-badge { display: inline-block; padding: 5px 10px; border: 1px solid transparent; border-radius: 999px; font-size: 13px; font-weight: 750; }
        .status-active { color: #11623b; border-color: #9ed0b2; background: #e6f4eb; }
        .status-inactive { color: #604500; border-color: #d8b84f; background: #fff0b8; }
        .status-unavailable { color: #475467; border-color: #c9d4cc; background: #f2f4f2; }
        @media (max-width: 480px) { body { padding: 14px; } main { padding: 23px 19px; } }
    </style>
</head>
<body>
    <main>
        <p class="brand">Unity SACCO</p>
        @if(($result ?? null) === 'success')
            <h1>Membership verified</h1>
            <p class="intro">The details match this membership record.</p>
            <section class="result" role="status" aria-label="Membership verification result">
                <h2>Membership status: <span class="status-badge status-{{ $membershipStatus }}">{{ $membershipStatus === 'unavailable' ? 'Unavailable' : ucfirst($membershipStatus) }}</span></h2>
                <p>Member name: <strong>{{ $memberName }}</strong></p>
                <p>Member number: <strong>{{ $memberNumber }}</strong></p>
                <p>Membership date: <strong>{{ $membershipDate ?? 'Unavailable' }}</strong></p>
            </section>
        @else
            <h1>Verify membership</h1>
            <p class="intro">Enter the member number and national ID associated with this membership QR code.</p>

            @if(($result ?? null) === 'revoked')
                <p class="notice" role="alert">This QR code has been revoked and is no longer valid.</p>
            @elseif(($result ?? null) === 'failure')
                <p class="notice" role="alert">We could not verify these details. Check them and try again.</p>
            @endif

            <form method="POST">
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
                <button type="submit">Check status</button>
            </form>
        @endif
    </main>
</body>
</html>
