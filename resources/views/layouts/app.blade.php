<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · Unity SACCO</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body class="app-shell">
    <div class="mobile-scrim" data-nav-close></div>
    <aside class="sidebar" id="primary-navigation" aria-label="Main navigation">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark" aria-hidden="true">U</span>
            <span><strong>Unity SACCO</strong><small>Membership Records</small></span>
        </a>
        <div class="nav-label">WORKSPACE</div>
        <nav class="side-nav">
            <a class="nav-link {{ request()->routeIs('dashboard', 'admin.dashboard', 'staff.dashboard') ? 'is-active' : '' }}" href="{{ route('dashboard') }}"><span class="nav-icon">D</span>Dashboard</a>
            <a class="nav-link {{ request()->routeIs('members.index', 'members.show', 'members.edit') ? 'is-active' : '' }}" href="{{ route('members.index') }}"><span class="nav-icon">M</span>Members</a>
            <a class="nav-link {{ request()->routeIs('members.create') ? 'is-active' : '' }}" href="{{ route('members.create') }}"><span class="nav-icon">+</span>Register Member</a>
            <a class="nav-link {{ request()->routeIs('members.import*') ? 'is-active' : '' }}" href="{{ route('members.import') }}"><span class="nav-icon">I</span>Bulk CSV Import</a>
            @if(auth()->user()->isApproved() && in_array(auth()->user()->role, ['admin', 'staff'], true))
                <a class="nav-link {{ request()->routeIs('audit-logs.*') ? 'is-active' : '' }}" href="{{ route('audit-logs.index') }}"><span class="nav-icon">A</span>Audit Logs</a>
            @endif
            @if(auth()->user()->isApproved() && in_array(auth()->user()->role, ['admin', 'staff'], true))
                <a class="nav-link {{ request()->routeIs('members.intelligence') ? 'is-active' : '' }}" href="{{ route('members.intelligence') }}"><span class="nav-icon">!</span>Member Intelligence</a>
            @endif
            @if(auth()->user()->isAdministrator())
                <span class="nav-link is-disabled" aria-disabled="true"><span class="nav-icon">D</span>Duplicate Review</span>
                <a class="nav-link {{ request()->routeIs('admin.staff.*') ? 'is-active' : '' }}" href="{{ route('admin.staff.index') }}"><span class="nav-icon">S</span>Staff Management</a>
            @endif
            <span class="nav-link is-disabled" aria-disabled="true"><span class="nav-icon">R</span>Reports</span>
        </nav>
        <div class="sidebar-footer">
            <span class="status-dot"></span>
            <span>Secure staff workspace</span>
        </div>
    </aside>

    <div class="main-shell">
        <header class="topbar">
            <button class="icon-button menu-toggle" type="button" aria-label="Open navigation" aria-controls="primary-navigation" aria-expanded="false" data-nav-toggle>☰</button>
            <div class="topbar-title">@yield('title', 'Dashboard')</div>
            <div class="account-menu">
                <span class="avatar" aria-hidden="true">{{ strtoupper(substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="account-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->role === 'admin' ? 'Administrator' : 'Staff' }}</small></span>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="button button-quiet button-small" type="submit">Sign out</button></form>
            </div>
        </header>
        <main class="page-content">
            @yield('content')
        </main>
    </div>
</body>
</html>
