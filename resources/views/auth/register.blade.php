<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Request staff access · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body class="auth-page">
    <main class="auth-wrap auth-wrap-wide">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="page-title">
            <div class="eyebrow">STAFF PORTAL</div>
            <h1 id="page-title">Request staff access</h1>
            <p class="muted">An administrator must approve your account before you can access member records.</p>
            @if($errors->any())<div class="alert alert-error" role="alert">Please review the highlighted fields.</div>@endif
            <form method="POST" action="{{ route('staff.register.store') }}" class="form-stack">
                @csrf
                <div class="field"><label for="name">Full name <span class="required">*</span></label><input id="name" name="name" value="{{ old('name') }}" autocomplete="name" required maxlength="150">@error('name')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="email">Staff email <span class="required">*</span></label><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required>@error('email')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="phone">Phone number <span class="required">*</span></label><input id="phone" name="phone" type="tel" value="{{ old('phone') }}" placeholder="0712345678" autocomplete="tel" required aria-describedby="phone-help"><small id="phone-help" class="field-help">Use a Kenyan mobile number, such as 0712345678 or +254712345678.</small>@error('phone')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="password">Password <span class="required">*</span></label><input id="password" name="password" type="password" autocomplete="new-password" minlength="10" required data-password-strength><small class="field-help">Use at least 10 characters.</small><div class="strength-row" aria-live="polite"><span>Password strength</span><strong data-strength-label>Not entered</strong></div><div class="strength-track"><span data-strength-meter></span></div>@error('password')<p class="field-error">{{ $message }}</p>@enderror</div>
                <div class="field"><label for="password_confirmation">Confirm password <span class="required">*</span></label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required></div>
                <button class="button button-primary button-full" type="submit">Submit access request</button>
            </form>
            <p class="auth-footnote">Already registered? <a href="{{ route('login') }}">Sign in</a></p>
        </section>
        <p class="auth-privacy">Account requests are reviewed by Unity SACCO administrators.</p>
    </main>
</body>
</html>
