@extends('layouts.app')

@section('title', 'Staff Management')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">ADMINISTRATION</div><h1>Staff Management</h1><p class="muted">Review staff accounts, approval state, and access.</p></div>
    </div>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif

    <section class="panel">
        <form method="GET" action="{{ route('admin.staff.index') }}" class="filter-bar" role="search">
            <div class="field"><label for="staff-search">Search staff</label><input id="staff-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Name, username, or email"></div>
            <div class="field"><label for="staff-status">Account status</label><select id="staff-status" name="status"><option value="">All statuses</option>@foreach(['pending', 'active', 'inactive', 'suspended'] as $status)<option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
            <button class="button button-secondary" type="submit">Filter</button>
            @if(($filters['search'] ?? '') !== '' || ($filters['status'] ?? '') !== '')<a class="button button-quiet" href="{{ route('admin.staff.index') }}">Clear</a>@endif
        </form>

        @if($staff->isEmpty())
            <div class="empty-state"><strong>No staff accounts found</strong><p>Try changing the search or status filter.</p></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th>Approval</th><th>Created</th><th>Approver</th><th>Profile</th></tr></thead><tbody>
                @foreach($staff as $account)
                    <tr>
                        <td>{{ $account->name }}</td><td>{{ $account->username ?: '—' }}</td><td>{{ $account->email }}</td><td>{{ $account->phone ?: '—' }}</td>
                        <td>{{ ucfirst($account->role) }}</td><td><span class="status-badge status-{{ $account->status === 'active' ? 'active' : ($account->status === 'suspended' ? 'suspended' : 'inactive') }}">{{ ucfirst($account->status) }}</span></td>
                        <td>{{ $account->approved_at ? 'Approved · '.$account->approved_at->format('d M Y') : 'Not approved' }}</td><td>{{ $account->created_at?->format('d M Y') ?? '—' }}</td><td>{{ $account->approver?->name ?? '—' }}</td>
                        <td><a href="{{ route('admin.staff.show', $account) }}">View</a></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <div class="pagination-wrap">{{ $staff->links() }}</div>
        @endif
    </section>
@endsection
