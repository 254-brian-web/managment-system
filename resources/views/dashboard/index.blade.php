@extends('layouts.app')

@section('title', $isAdmin ? 'Admin Dashboard' : 'Staff Dashboard')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>{{ $isAdmin ? 'Admin Dashboard' : 'Staff Dashboard' }}</h1><p class="muted">A secure workspace for accurate and accountable member records.</p></div>
        <span class="date-chip">{{ now()->timezone('Africa/Nairobi')->format('D, d M Y') }}</span>
    </div>

    <div class="stat-grid" aria-label="Membership summary">
        <a class="stat-card stat-card-link" href="{{ route('members.index') }}"><span class="stat-icon icon-green">M</span><div><p>Total Members</p><strong>{{ number_format($totalMembers) }}</strong><small>Registered member records</small></div></a>
        <a class="stat-card stat-card-link" href="{{ route('members.index', ['status' => 'active']) }}"><span class="stat-icon icon-green">✓</span><div><p>Active Members</p><strong>{{ number_format($activeMembers) }}</strong><small>Current active status</small></div></a>
        <a class="stat-card stat-card-link" href="{{ route('members.intelligence') }}"><span class="stat-icon icon-amber">#</span><div><p>Flagged Duplicates</p><strong>{{ number_format($duplicateMembers) }}</strong><small>Distinct members in duplicate groups</small></div></a>
        <a class="stat-card stat-card-link" href="{{ route('members.intelligence') }}"><span class="stat-icon icon-amber">!</span><div><p>Incomplete Records</p><strong>{{ number_format($incompleteMembers) }}</strong><small>Missing required information</small></div></a>
    </div>

    <div class="dashboard-grid">
        <section class="panel chart-panel">
            <div class="panel-heading"><div><h2>Registrations per Month</h2><p class="muted">New member records created in the last 12 months</p></div></div>
            <ol class="registration-chart" aria-label="Member registrations per month">
                @foreach($registrationsByMonth as $month)
                    @php($barHeight = $month['count'] > 0 ? max(8, round($month['count'] / $chartMax * 100)) : 0)
                    <li class="registration-month" title="{{ $month['title'] }}: {{ $month['count'] }} registrations">
                        <strong>{{ $month['count'] }}</strong>
                        <span class="registration-bar-track" aria-hidden="true"><svg viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false"><rect x="0" y="{{ 100 - $barHeight }}" width="100" height="{{ $barHeight }}" /></svg></span>
                        <span class="registration-month-label">{{ $month['label'] }}</span>
                    </li>
                @endforeach
            </ol>
        </section>
        <section class="panel quick-panel">
            <div class="panel-heading"><div><h2>Quick Actions</h2><p class="muted">Common staff tasks</p></div></div>
            <div class="quick-actions">
                <a class="quick-action" href="{{ route('members.create') }}"><span>+</span><div><strong>Register Member</strong><small>Add a member to the SACCO register</small></div></a>
                <a class="quick-action" href="{{ route('members.intelligence') }}"><span>#</span><div><strong>Review Member Intelligence</strong><small>Check duplicate identifiers and incomplete records</small></div></a>
                <a class="quick-action" href="{{ route('members.import') }}"><span>⇧</span><div><strong>Import CSV</strong><small>Upload and review member records</small></div></a>
            </div>
        </section>
    </div>

    <section class="panel activity-panel">
        <div class="panel-heading"><div><h2>Recent Activity</h2><p class="muted">Latest recorded system actions</p></div><a class="button button-secondary button-small" href="{{ route('audit-logs.index') }}">View audit logs</a></div>
        @if($recentAuditEvents->isEmpty())
            <div class="empty-state"><span class="empty-icon">◷</span><strong>No recent activity</strong><p>Recorded system events will appear here.</p></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th scope="col">Date and time</th><th scope="col">Actor</th><th scope="col">Event/action</th></tr></thead><tbody>
                @foreach($recentAuditEvents as $event)
                    <tr><td>{{ $event->created_at?->timezone('Africa/Nairobi')->format('d M Y H:i:s') }}</td><td>{{ $event->user?->name ?? 'System or unavailable account' }}</td><td>{{ $event->action }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </section>
@endsection
