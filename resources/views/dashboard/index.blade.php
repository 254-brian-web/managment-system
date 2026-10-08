@extends('layouts.app')

@section('title', $isAdmin ? 'Admin Dashboard' : 'Staff Dashboard')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>{{ $isAdmin ? 'Admin Dashboard' : 'Staff Dashboard' }}</h1><p class="muted">A secure workspace for accurate and accountable member records.</p></div>
        <span class="date-chip">{{ now()->timezone('Africa/Nairobi')->format('D, d M Y') }}</span>
    </div>

    <div class="stat-grid" aria-label="Membership summary">
        <article class="stat-card"><span class="stat-icon icon-green">♙</span><div><p>Total Members</p><strong>—</strong><small>Member records module is upcoming</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-green">✓</span><div><p>Active Members</p><strong>—</strong><small>Member records module is upcoming</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-amber">◎</span><div><p>Flagged Duplicates</p><strong>—</strong><small>Review tools are planned</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-amber">◷</span><div><p>Incomplete Records</p><strong>—</strong><small>Data-quality tools are planned</small></div></article>
    </div>

    <div class="dashboard-grid">
        <section class="panel chart-panel">
            <div class="panel-heading"><div><h2>Registrations per Month</h2><p class="muted">Monthly membership trend</p></div><span class="subtle-badge">Coming in a later phase</span></div>
            <div class="chart-placeholder" role="img" aria-label="Monthly registration chart will be available after member registration is implemented"><div class="chart-lines"><i></i><i></i><i></i><i></i></div><p>Registration data will appear here</p></div>
        </section>
        <section class="panel quick-panel">
            <div class="panel-heading"><div><h2>Quick Actions</h2><p class="muted">Common staff tasks</p></div></div>
            <div class="quick-actions">
                <a class="quick-action" href="{{ route('members.create') }}"><span>+</span><div><strong>Register Member</strong><small>Add a member to the SACCO register</small></div></a>
                @if($isAdmin)<div class="quick-action is-upcoming"><span>◎</span><div><strong>Review Duplicates</strong><small>Available in the duplicate review phase</small></div></div>@endif
                <div class="quick-action is-upcoming"><span>⇧</span><div><strong>Import CSV</strong><small>Available in the import phase</small></div></div>
            </div>
        </section>
    </div>

    <section class="panel activity-panel">
        <div class="panel-heading"><div><h2>Recent Activity</h2><p class="muted">A record of important system actions</p></div><span class="subtle-badge">Audit history will populate as modules are added</span></div>
        <div class="empty-state"><span class="empty-icon">◷</span><strong>No recent activity yet</strong><p>Sign-in and account events will appear here when audit history is enabled.</p></div>
    </section>
@endsection
