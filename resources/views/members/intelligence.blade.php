@extends('layouts.app')

@section('title', 'Member Intelligence')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">MEMBER RECORDS</p>
        <h1>Member Intelligence</h1>
        <p class="muted">Review possible duplicate identifiers and records missing required information. Findings do not change member records. National IDs are masked and shared contact values are withheld from downloads.</p>
    </div>
    <div class="heading-actions">
        <a class="button button-secondary" href="{{ route('members.intelligence.export') }}">Download CSV report</a>
        <a class="button button-secondary" href="{{ route('members.index') }}">View members</a>
    </div>
</div>

<div class="stat-grid intelligence-stats">
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">#</span><div><p>Duplicate member numbers</p><strong>{{ $duplicate_member_number_count }}</strong><small>Member records involved</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">ID</span><div><p>Duplicate national IDs</p><strong>{{ $duplicate_national_id_count }}</strong><small>Member records involved</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">@</span><div><p>Shared email addresses</p><strong>{{ $email_duplicate_count }}</strong><small>Possible shared contacts</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">☎</span><div><p>Shared phone numbers</p><strong>{{ $phone_duplicate_count }}</strong><small>Possible shared contacts</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-green" aria-hidden="true">A</span><div><p>Possible name matches</p><strong>{{ $possible_name_match_count }}</strong><small>Groups for staff review</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-green" aria-hidden="true">!</span><div><p>Incomplete records</p><strong>{{ $incomplete_member_count }}</strong><small>Missing required information</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-green" aria-hidden="true">M</span><div><p>Total members reviewed</p><strong>{{ $total_members }}</strong><small>Read-only review</small></div></article>
</div>

<section class="panel">
    <div class="panel-heading"><div><h2>Additional format checks (Python)</h2><p class="muted">Checks nonblank national IDs and mobile numbers against the existing registration formats.</p></div></div>
    @if(! $qualityAnalysis['available'])
        <div class="alert alert-error" role="status">{{ $qualityAnalysis['message'] }}</div>
    @elseif($qualityAnalysis['findings'] === [])
        <p class="intelligence-clear">No additional format issues found across {{ number_format($qualityAnalysis['summary']['records_analyzed']) }} records.</p>
    @else
        <p class="muted">{{ number_format($qualityAnalysis['summary']['finding_count']) }} format issues across {{ number_format($qualityAnalysis['summary']['records_analyzed']) }} records. These checks do not change member data.</p>
        <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Field</th><th>Finding</th></tr></thead><tbody>
            @foreach($qualityAnalysis['findings'] as $finding)
                <tr>
                    <td><a href="{{ route('members.show', $finding['member']) }}">{{ $finding['member']->member_number ?: 'Member profile' }}</a></td>
                    <td>{{ str($finding['field'])->replace('_', ' ')->title() }}</td>
                    <td>{{ $finding['code'] === 'invalid_national_id_format' ? 'National ID format is invalid' : 'Mobile number format is invalid' }}</td>
                </tr>
            @endforeach
        </tbody></table></div>
    @endif
</section>

@if($total_members === 0)
    <section class="panel empty-state intelligence-empty">
        <span class="empty-icon" aria-hidden="true">◎</span>
        <strong>No member records yet</strong>
        <p>Intelligence findings will appear after members are registered or imported.</p>
    </section>
@else
    <div class="intelligence-sections">
        <section class="panel">
            <div class="panel-heading"><div><h2>Duplicate member numbers</h2><p class="muted">Values are compared using database collation after surrounding whitespace is ignored.</p></div></div>
            @forelse($member_number_duplicates as $group)
                <div class="intelligence-group">
                    <h3>Repeated member number: {{ $group->first()->member_number }}</h3>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>National ID</th><th>Profile</th></tr></thead><tbody>
                        @foreach($group as $member)
                            <tr><td>{{ $member->full_name ?: 'Name missing' }}</td><td>{{ $member->member_number }}</td><td>{{ $member->national_id ? '••••'.substr($member->national_id, -2) : 'Missing' }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                        @endforeach
                    </tbody></table></div>
                </div>
            @empty
                <p class="intelligence-clear">No duplicate member numbers found.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Duplicate national IDs</h2><p class="muted">Repeated normalized National IDs are exact identifier matches under the database collation. IDs are masked here; review any finding through its member profile.</p></div></div>
            @forelse($national_id_duplicates as $group)
                <div class="intelligence-group">
                    <h3>Possible duplicate: ••••{{ substr($group->first()->national_id, -2) }}</h3>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>National ID</th><th>Profile</th></tr></thead><tbody>
                        @foreach($group as $member)
                            <tr><td>{{ $member->full_name ?: 'Name missing' }}</td><td>{{ $member->member_number }}</td><td>••••{{ substr($member->national_id, -2) }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                        @endforeach
                    </tbody></table></div>
                </div>
            @empty
                <p class="intelligence-clear">No duplicate national IDs found.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Shared email addresses</h2><p class="muted">Email is compared without surrounding whitespace and case differences. A shared address is a review signal, not proof of duplicate identity; values are withheld here.</p></div></div>
            @forelse($email_duplicates as $group)
                <div class="intelligence-group">
                    <h3>Possible shared contact · {{ $group->count() }} member records</h3>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>Profile</th></tr></thead><tbody>
                        @foreach($group as $member)
                            <tr><td>{{ $member->full_name ?: 'Name missing' }}</td><td>{{ $member->member_number ?: 'Missing' }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                        @endforeach
                    </tbody></table></div>
                </div>
            @empty
                <p class="intelligence-clear">No shared email addresses found.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Shared phone numbers</h2><p class="muted">Validated Kenyan mobile numbers are compared after trimming whitespace; +254 and local formats are normalized using registration rules. Shared numbers are not proof of duplicate identity, and values are withheld here.</p></div></div>
            @forelse($phone_duplicates as $group)
                <div class="intelligence-group">
                    <h3>Possible shared contact · {{ $group->count() }} member records</h3>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>Profile</th></tr></thead><tbody>
                        @foreach($group as $member)
                            <tr><td>{{ $member->full_name ?: 'Name missing' }}</td><td>{{ $member->member_number ?: 'Missing' }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                        @endforeach
                    </tbody></table></div>
                </div>
            @empty
                <p class="intelligence-clear">No shared phone numbers found.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Possible name matches</h2><p class="muted">Names are compared case-insensitively after whitespace is trimmed and repeated whitespace is collapsed. Common names may belong to different people; review without merging records.</p></div></div>
            @forelse($possible_name_matches as $group)
                <div class="intelligence-group">
                    <h3>Possible same name: {{ $group->first()->full_name }}</h3>
                    <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>Profile</th></tr></thead><tbody>
                        @foreach($group as $member)
                            <tr><td>{{ $member->full_name }}</td><td>{{ $member->member_number ?: 'Missing' }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                        @endforeach
                    </tbody></table></div>
                </div>
            @empty
                <p class="intelligence-clear">No possible name matches found.</p>
            @endforelse
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Incomplete records</h2><p class="muted">Required fields follow member registration validation. Optional details are not treated as missing.</p></div></div>
            @if($incomplete_members->isEmpty())
                <p class="intelligence-clear">No missing required information found.</p>
            @else
                <div class="table-scroll"><table class="data-table"><thead><tr><th>Member</th><th>Member number</th><th>National ID</th><th>Missing required fields</th><th>Profile</th></tr></thead><tbody>
                    @foreach($incomplete_members as $member)
                        <tr><td>{{ $member->full_name ?: 'Name missing' }}</td><td>{{ $member->member_number ?: 'Missing' }}</td><td>{{ $member->national_id ? '••••'.substr($member->national_id, -2) : 'Missing' }}</td><td>{{ collect($member->missing_fields)->map(fn ($field) => str($field)->replace('_', ' ')->title())->join(', ') }}</td><td><a href="{{ route('members.show', $member) }}">Open profile</a></td></tr>
                    @endforeach
                </tbody></table></div>
            @endif
        </section>
    </div>
@endif
@endsection
