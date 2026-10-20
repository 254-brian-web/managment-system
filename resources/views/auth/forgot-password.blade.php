<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Forgot password · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-wrap">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="page-title">
            <div class="eyebrow">STAFF PORTAL</div>
            <h1 id="page-title">Reset your password</h1>
            <p class="muted">Enter the email address registered to your account. If it matches, we will send a time-limited reset link.</p>
            @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
            <form method="POST" action="{{ route('password.email') }}" class="form-stack">
                @csrf
                <div class="field">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
                    @error('email')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button class="button button-primary button-full" type="submit">Send reset link</button>
            </form>
            <p class="auth-footnote"><a href="{{ route('login') }}">Return to sign in</a></p>
        </section>
        <p class="auth-privacy">Member information is available only to approved SACCO staff.</p>
    </main>
</body>
</html>
