@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    <div class="page-heading">
        <div>
            <p class="eyebrow">UNITY SACCO · MEMBERSHIP</p>
            <h1>Reports</h1>
            <p class="muted">Membership totals, registration trends, and a filtered registration history.</p>
            <p class="report-generated muted">Generated {{ $generatedAt }} · Reporting period: {{ $reportPeriod }}</p>
        </div>
        <div class="heading-actions">
            <a class="button button-secondary" href="{{ route('reports.export', request()->query()) }}">Download CSV</a>
            <button class="button button-secondary" type="button" data-print-reports>Print / Save PDF</button>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-error" role="alert">
            <strong>Report filters need attention.</strong>
            <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="stat-grid" aria-label="Membership report summary">
        <article class="stat-card"><span class="stat-icon icon-green">M</span><div><p>Total registered members</p><strong>{{ number_format($totalMembers) }}</strong><small>All member records</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-green">✓</span><div><p>Active members</p><strong>{{ number_format($activeMembers) }}</strong><small>Current active status</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-amber">○</span><div><p>Inactive members</p><strong>{{ number_format($inactiveMembers) }}</strong><small>Current inactive status</small></div></article>
        <article class="stat-card"><span class="stat-icon icon-green">+</span><div><p>Registered this month</p><strong>{{ number_format($registeredThisMonth) }}</strong><small>Based on record creation date</small></div></article>
    </div>

    <section class="panel report-filter-panel">
        <div class="panel-heading"><div><h2>Registration history period</h2><p class="muted">Choose dates when records were added to the system. Current report period: {{ $reportPeriod }}.</p></div></div>
        <form class="filter-bar report-filter" method="GET" action="{{ route('reports.index') }}" data-report-filter>
            <div class="field"><label for="from_date">From date</label><input id="from_date" name="from_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('from_date', $filters['from_date'] ?? '') }}" @if($errors->has('from_date')) aria-invalid="true" aria-describedby="from-date-error" @endif>@error('from_date')<span class="field-error" id="from-date-error">{{ $message }}</span>@enderror</div>
            <div class="field"><label for="to_date">To date</label><input id="to_date" name="to_date" type="date" max="{{ now()->toDateString() }}" value="{{ old('to_date', $filters['to_date'] ?? '') }}" @if($errors->has('to_date')) aria-invalid="true" aria-describedby="to-date-error" @endif>@error('to_date')<span class="field-error" id="to-date-error">{{ $message }}</span>@enderror</div>
            <button class="button button-primary" type="submit">Apply dates</button>
            <a class="button button-secondary" href="{{ route('reports.index') }}">Clear</a>
            <span class="report-loading muted" data-report-loading role="status" hidden>Loading report…</span>
        </form>
    </section>

    <div class="dashboard-grid reports-grid">
        <section class="panel chart-panel">
            <div class="panel-heading"><div><h2>Monthly registrations</h2><p class="muted">New member records created in the last 12 months</p></div></div>
            @if($totalMembers === 0)
                <div class="empty-state"><strong>No member records yet</strong><p>Registration trends will appear when members are added.</p></div>
            @else
                @php($chartMax = max(1, ...array_column($registrationsByMonth, 'count')))
                <ol class="registration-chart" aria-label="Member registrations per month">
                    @foreach($registrationsByMonth as $month)
                        @php($barHeight = $month['count'] > 0 ? max(8, round($month['count'] / $chartMax * 100)) : 0)
                        <li class="registration-month" title="{{ $month['title'] }}: {{ $month['count'] }} registrations"><strong>{{ $month['count'] }}</strong><span class="registration-bar-track" aria-hidden="true"><svg viewBox="0 0 100 100" preserveAspectRatio="none" focusable="false"><rect x="0" y="{{ 100 - $barHeight }}" width="100" height="{{ $barHeight }}" /></svg></span><span class="registration-month-label">{{ $month['label'] }}</span></li>
                    @endforeach
                </ol>
            @endif
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Membership status</h2><p class="muted">Current active and inactive records</p></div></div>
            @if($totalMembers === 0)
                <div class="empty-state"><strong>No status totals yet</strong><p>Member status breakdown will appear when records exist.</p></div>
            @else
                <dl class="report-breakdown">
                    <div><dt><span class="status-dot"></span> Active</dt><dd>{{ number_format($activeMembers) }} <small>({{ number_format($activeMembers / $totalMembers * 100, 1) }}%)</small></dd></div>
                    <div><dt><span class="status-dot report-status-inactive"></span> Inactive</dt><dd>{{ number_format($inactiveMembers) }} <small>({{ number_format($inactiveMembers / $totalMembers * 100, 1) }}%)</small></dd></div>
                </dl>
            @endif
        </section>
    </div>

    <section class="panel">
        <div class="panel-heading"><div><h2>Gender distribution</h2><p class="muted">Counts based on recorded gender values; blank values are grouped as Not specified.</p></div></div>
        @if($genderDistribution === [])
            <div class="empty-state"><strong>No member records yet</strong><p>Gender distribution will appear when members are added.</p></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th scope="col">Gender</th><th scope="col">Members</th></tr></thead><tbody>
                @foreach($genderDistribution as $gender => $count)
                    <tr><td>{{ $gender }}</td><td>{{ number_format($count) }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-heading"><div><h2>Registration history</h2><p class="muted">Member number, name, registration date, membership date, gender, and current status. Contact details and National IDs are excluded.</p></div></div>
        @if($registrationHistory->isEmpty())
            <div class="empty-state"><strong>No registrations in this period</strong><p>Adjust the date range or clear the filters to view other records.</p></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th scope="col">Member number</th><th scope="col">Member name</th><th scope="col">Registered</th><th scope="col">Membership date</th><th scope="col">Gender</th><th scope="col">Status</th></tr></thead><tbody>
                @foreach($registrationHistory as $member)
                    <tr><td>{{ $member->member_number }}</td><td>{{ $member->full_name ?: 'Name not provided' }}</td><td>{{ $member->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</td><td>{{ $member->joined_at?->format('d M Y') ?? '—' }}</td><td>{{ $member->gender ?: 'Not specified' }}</td><td>{{ str($member->status)->replace('_', ' ')->title() }}</td></tr>
                @endforeach
            </tbody></table></div>
            <div class="pagination-wrap">{{ $registrationHistory->links() }}</div>
        @endif
    </section>
@endsection
