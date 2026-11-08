@extends('layouts.app')

@section('title', 'Staff Account')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">ADMINISTRATION · STAFF</div><h1>{{ $user->name }}</h1><p class="muted">Account details and administrative history.</p></div>
        <div class="button-row">
            @if($user->role === 'staff')<a class="button button-primary" href="{{ route('admin.staff.edit', $user) }}">Edit details</a>@endif
            <a class="button button-secondary" href="{{ route('admin.staff.index') }}">Back to staff directory</a>
        </div>
    </div>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif

    <div class="dashboard-grid staff-detail-grid">
        <section class="panel">
            <div class="panel-heading"><div><h2>Account details</h2><p class="muted">Authentication credentials are never shown here.</p></div></div>
            <dl class="staff-details">
                <div><dt>Full name</dt><dd>{{ $user->name }}</dd></div>
                <div><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Phone</dt><dd>{{ $user->phone ?: 'Not provided' }}</dd></div>
                <div><dt>Role</dt><dd>{{ ucfirst($user->role) }}</dd></div>
                <div><dt>Account status</dt><dd>{{ ucfirst($user->status) }}</dd></div>
                <div><dt>Created</dt><dd>{{ $user->created_at?->format('d M Y, H:i') ?? '—' }}</dd></div>
                <div><dt>Approval</dt><dd>{{ $user->approved_at ? 'Approved '.$user->approved_at->format('d M Y, H:i') : 'Not approved' }}</dd></div>
                <div><dt>Approved by</dt><dd>{{ $user->approver?->name ?? ($user->approved_at ? 'Configured administrator' : '—') }}</dd></div>
            </dl>
        </section>

        <section class="panel">
            <div class="panel-heading"><div><h2>Account actions</h2><p class="muted">Administrative actions are recorded in the audit history.</p></div></div>
            @if($user->is(auth()->user()))
                <p class="muted">You cannot change your own account status.</p>
            @elseif($user->role === 'staff' && $user->status === 'pending')
                <p class="muted">This staff request has not yet been approved.</p>
                <form method="POST" action="{{ route('admin.staff.approve', $user) }}">@csrf<button class="button button-primary" type="submit">Approve Staff Account</button></form>
            @elseif(in_array($user->status, ['active', 'pending'], true))
                <p class="muted">Deactivation preserves this account and blocks sign-in and protected access.</p>
                <form method="POST" action="{{ route('admin.staff.deactivate', $user) }}" data-confirm="Deactivate this account? The user will lose access immediately.">
                    @csrf @method('PATCH')<button class="button button-danger" type="submit">Deactivate Account</button>
                </form>
            @elseif($user->status === 'inactive')
                <p class="muted">Reactivation restores the previously approved state, or returns an unapproved account to pending.</p>
                <form method="POST" action="{{ route('admin.staff.reactivate', $user) }}" data-confirm="Reactivate this account?">
                    @csrf @method('PATCH')<button class="button button-primary" type="submit">Reactivate Account</button>
                </form>
            @else
                <p class="muted">This account is blocked for another reason and cannot be reactivated through Staff Management.</p>
            @endif
        </section>
    </div>

    <section class="panel activity-panel">
        <div class="panel-heading"><div><h2>Account and approval history</h2><p class="muted">Recent staff-management events</p></div></div>
        @if($history->isEmpty())
            <div class="empty-state"><strong>No account history recorded</strong></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th>Event</th><th>By</th><th>Date</th></tr></thead><tbody>
                @foreach($history as $event)
                    <tr><td>{{ match($event->action) { 'staff.registration_requested' => 'Registration requested', 'staff.account_approved' => 'Account approved', 'staff.account_deactivated' => 'Account deactivated', 'staff.account_reactivated' => 'Account reactivated', 'staff.account_updated' => 'Account details updated', default => 'Account updated' } }}</td><td>{{ $event->user?->name ?? 'Self-service request' }}</td><td>{{ $event->created_at?->format('d M Y, H:i') ?? '—' }}</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </section>
@endsection
