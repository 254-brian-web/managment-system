<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Membership Card · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body class="auth-page">
    <main class="public-card-shell">
        <a class="auth-brand" href="{{ route('membership.status.form') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        @include('members._card-content')
    </main>
</body>
</html>
