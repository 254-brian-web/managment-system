@extends('layouts.app')

@section('title', 'Member Intelligence')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">MEMBER RECORDS</p>
        <h1>Member Intelligence</h1>
        <p class="muted">Review possible duplicate identifiers and records missing required information. Findings do not change member records.</p>
    </div>
    <a class="button button-secondary" href="{{ route('members.index') }}">View members</a>
</div>

<div class="stat-grid intelligence-stats">
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">#</span><div><p>Duplicate member numbers</p><strong>{{ $duplicate_member_number_count }}</strong><small>Member records involved</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-amber" aria-hidden="true">ID</span><div><p>Duplicate national IDs</p><strong>{{ $duplicate_national_id_count }}</strong><small>Member records involved</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-green" aria-hidden="true">!</span><div><p>Incomplete records</p><strong>{{ $incomplete_member_count }}</strong><small>Missing required information</small></div></article>
    <article class="stat-card"><span class="stat-icon icon-green" aria-hidden="true">M</span><div><p>Total members reviewed</p><strong>{{ $total_members }}</strong><small>Read-only review</small></div></article>
</div>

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
                    <h3>Possible duplicate: {{ $group->first()->member_number }}</h3>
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
            <div class="panel-heading"><div><h2>Duplicate national IDs</h2><p class="muted">National IDs are masked here; review any finding through its member profile.</p></div></div>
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
