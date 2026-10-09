<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Sign in · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="auth-page">
    <main class="auth-wrap">
        <a class="auth-brand" href="{{ route('login') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <section class="auth-card" aria-labelledby="page-title">
            <div class="eyebrow">STAFF PORTAL</div>
            <h1 id="page-title">Welcome back</h1>
            <p class="muted">Sign in to securely manage membership records.</p>

            @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
            @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif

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
            <p class="auth-footnote">Need a staff account? <a href="{{ route('staff.register') }}">Register as staff</a></p>
        </section>
        <p class="auth-privacy">Member information is available only to approved SACCO staff.</p>
    </main>
</body>
</html>
