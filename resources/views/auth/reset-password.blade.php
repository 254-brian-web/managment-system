<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Choose a new password · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-wrap">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="page-title">
            <div class="eyebrow">STAFF PORTAL</div>
            <h1 id="page-title">Choose a new password</h1>
            <p class="muted">Use at least 10 characters. This link expires after 24 hours.</p>
            @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('password.update') }}" class="form-stack">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="field">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="email" required autofocus>
                    @error('email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="password">New password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" maxlength="200" required>
                    @error('password')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" maxlength="200" required>
                </div>
                <button class="button button-primary button-full" type="submit">Reset password</button>
            </form>
            <p class="auth-footnote"><a href="{{ route('login') }}">Return to sign in</a></p>
        </section>
        <p class="auth-privacy">Member information is available only to approved SACCO staff.</p>
    </main>
</body>
</html>
