<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Account status') · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="app-shell pending-shell">
    <header class="pending-topbar">
        <a class="auth-brand" href="{{ route('dashboard') }}"><span class="brand-mark">U</span><span><strong>Unity SACCO</strong><small>Membership Records</small></span></a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="button button-quiet" type="submit">Sign out</button></form>
    </header>
    <main class="page-content pending-content">@yield('content')</main>
</body>
</html>
