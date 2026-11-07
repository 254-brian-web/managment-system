<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body class="auth-page" data-login-page data-clear-auth-marker="{{ session()->has('status') || session()->has('timeout_notice') ? 'true' : 'false' }}" data-session-status-url="{{ route('session.status') }}" data-login-url="{{ route('login') }}">
    <main class="auth-wrap">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="page-title">
            <div class="eyebrow">STAFF PORTAL</div>
            <h1 id="page-title">Welcome back</h1>
            <p class="muted">Sign in to securely manage membership records.</p>

            @if(session('timeout_notice'))<div class="alert alert-error" role="alert">{{ session('timeout_notice') }}</div>@endif
            @if(!session('timeout_notice') && request()->query('session') === 'ended')<div class="alert alert-error" role="alert">Your sign-in is no longer active. Please log in again.</div>@endif
            @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
            <div class="alert alert-error" role="alert" data-session-check-error hidden>
                <span data-session-check-message></span>
                <button class="button button-secondary button-small" type="button" data-session-check-retry>Retry session check</button>
            </div>

            <form method="POST" action="{{ route('login.store') }}" class="form-stack">
                @csrf
                <div class="field">
                    <label for="login">Email or username</label>
                    <input id="login" name="login" type="text" value="{{ old('login') }}" autocomplete="username" required autofocus aria-invalid="{{ $errors->has('login') ? 'true' : 'false' }}">
                    @error('login')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                    @error('password')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <label class="check-row"><input type="checkbox" name="remember" value="1"><span>Remember me on this device</span></label>
                <button class="button button-primary button-full" type="submit">Sign in</button>
            </form>
            <p class="auth-footnote"><a href="{{ route('password.request') }}">Forgot Password?</a></p>
            <p class="auth-footnote"><a href="{{ route('membership.scanner') }}">Check Membership Status</a></p>
            <p class="auth-footnote">Need a staff account? <a href="{{ route('staff.register') }}">Register as staff</a></p>
        </section>
        <p class="auth-privacy">Member information is available only to approved SACCO staff.</p>
    </main>
</body>
</html>
