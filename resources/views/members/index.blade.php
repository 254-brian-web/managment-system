@extends('layouts.app')

@section('title', 'Members')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>Members</h1><p class="muted">Search and manage member records.</p></div>
        <div class="heading-actions"><a class="button button-secondary" href="{{ route('members.export', request()->only(['search', 'status', 'sort', 'direction'])) }}">Export CSV</a><a class="button button-secondary" href="{{ route('members.import') }}">Import CSV</a><a class="button button-primary" href="{{ route('members.create') }}">Register member</a></div>
    </div>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif

    <section class="panel member-list-panel" aria-labelledby="member-list-title">
        <div class="panel-heading"><div><h2 id="member-list-title">Member register</h2><p class="muted">{{ $members->total() }} {{ \Illuminate\Support\Str::plural('record', $members->total()) }}</p></div></div>
        <form method="GET" action="{{ route('members.index') }}" class="member-filters">
            <div class="field filter-search"><label for="search">Search members</label><input id="search" name="search" type="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, member number, ID, phone or email"></div>
            <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">All statuses</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select></div>
            <div class="field"><label for="sort">Sort by</label><select id="sort" name="sort"><option value="created_at" @selected(($filters['sort'] ?? 'created_at') === 'created_at')>Recently added</option><option value="member_number" @selected(($filters['sort'] ?? '') === 'member_number')>Member number</option><option value="full_name" @selected(($filters['sort'] ?? '') === 'full_name')>Name</option><option value="joined_at" @selected(($filters['sort'] ?? '') === 'joined_at')>Membership date</option></select></div>
            <div class="field"><label for="direction">Order</label><select id="direction" name="direction"><option value="desc" @selected(($filters['direction'] ?? 'desc') === 'desc')>Descending</option><option value="asc" @selected(($filters['direction'] ?? '') === 'asc')>Ascending</option></select></div>
            <div class="filter-actions"><button class="button button-primary" type="submit">Apply filters</button><a class="button button-secondary" href="{{ route('members.index') }}">Clear</a></div>
        </form>

        @if($members->isEmpty())
            <div class="empty-state member-empty"><span class="empty-icon" aria-hidden="true">M</span><strong>{{ ($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '' ? 'No matching members found' : 'No members registered yet' }}</strong><p>{{ ($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '' ? 'Try another search term or clear the filters.' : 'Register the first member to begin building the SACCO register.' }}</p>@if(($filters['search'] ?? '') === '' && ($filters['status'] ?? '') === '')<a class="button button-primary" href="{{ route('members.create') }}">Register first member</a>@endif</div>
        @else
            <div class="table-scroll">
                <table class="data-table">
                    <thead><tr><th scope="col">Member number</th><th scope="col">Name</th><th scope="col">National ID</th><th scope="col">Phone</th><th scope="col">Email</th><th scope="col">Status</th><th scope="col">Membership date</th><th scope="col"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach($members as $member)
                            <tr>
                                <td><a class="member-number" href="{{ route('members.show', $member) }}">{{ $member->member_number }}</a></td>
                                <td>{{ $member->full_name }}</td><td>{{ $member->national_id }}</td><td>{{ $member->phone }}</td><td>{{ $member->email ?: '—' }}</td>
                                <td><span class="status-badge status-{{ $member->status }}">{{ ucfirst($member->status) }}</span></td>
                                <td>{{ $member->joined_at?->format('d M Y') ?? '—' }}</td>
                                <td><a class="button button-secondary button-small" href="{{ route('members.show', $member) }}">View</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <nav class="pagination-bar" aria-label="Member list pagination">
                <span>Showing {{ $members->firstItem() }}–{{ $members->lastItem() }} of {{ $members->total() }}</span>
                <div class="pagination-actions">
                    @if($members->previousPageUrl())<a class="button button-secondary button-small" href="{{ $members->previousPageUrl() }}" rel="prev">Previous</a>@else<span class="button button-secondary button-small is-disabled" aria-disabled="true">Previous</span>@endif
                    <span class="page-count">Page {{ $members->currentPage() }} of {{ $members->lastPage() }}</span>
                    @if($members->nextPageUrl())<a class="button button-secondary button-small" href="{{ $members->nextPageUrl() }}" rel="next">Next</a>@else<span class="button button-secondary button-small is-disabled" aria-disabled="true">Next</span>@endif
                </div>
            </nav>
        @endif
    </section>
@endsection
