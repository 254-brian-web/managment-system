@extends('layouts.app')

@section('title', 'Member Profile')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBER PROFILE</div><h1>{{ $member->full_name }}</h1><p class="muted">Member number {{ $member->member_number }}</p></div>
        <div class="heading-actions"><a class="button button-secondary" href="{{ route('members.index') }}">Back to members</a><a class="button button-primary" href="{{ route('members.edit', $member) }}">Edit member</a></div>
    </div>
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    <div class="member-profile-grid">
        <section class="panel member-details-panel" aria-labelledby="profile-details-title">
            <div class="panel-heading"><div><h2 id="profile-details-title">Member information</h2><p class="muted">Personal and contact details</p></div><span class="status-badge status-{{ $member->status }}">{{ ucfirst($member->status) }}</span></div>
            <dl class="detail-grid">
                <div><dt>Member number</dt><dd>{{ $member->member_number }}</dd></div><div><dt>Full name</dt><dd>{{ $member->full_name }}</dd></div>
                <div><dt>National ID</dt><dd>{{ $member->national_id }}</dd></div><div><dt>Phone number</dt><dd>{{ $member->phone }}</dd></div>
                <div><dt>Email address</dt><dd>{{ $member->email ?: 'Not provided' }}</dd></div><div><dt>Date of birth</dt><dd>{{ $member->date_of_birth?->format('d M Y') ?? 'Not provided' }}</dd></div>
                <div><dt>Gender</dt><dd>{{ $member->gender ?: 'Not provided' }}</dd></div><div><dt>Residence</dt><dd>{{ $member->residence ?: 'Not provided' }}</dd></div>
                <div><dt>Membership date</dt><dd>{{ $member->joined_at?->format('d M Y') ?? 'Not provided' }}</dd></div><div><dt>Registered by</dt><dd>{{ $member->registrar?->name ?? 'System' }}</dd></div>
                <div><dt>Record created</dt><dd>{{ $member->created_at?->format('d M Y, H:i') }}</dd></div><div><dt>Last updated</dt><dd>{{ $member->updated_at?->format('d M Y, H:i') }}</dd></div>
            </dl>
        </section>
        <section class="panel status-panel" aria-labelledby="status-title">
            <div class="panel-heading"><div><h2 id="status-title">Membership status</h2><p class="muted">Change the member's current standing.</p></div></div>
            <form method="POST" action="{{ route('members.status', $member) }}" class="status-form">@csrf @method('PATCH')
                <div class="field"><label for="member-status">Status</label><select id="member-status" name="status"><option value="active" @selected($member->status === 'active')>Active</option><option value="inactive" @selected($member->status === 'inactive')>Inactive</option></select>@error('status')<p class="field-error">{{ $message }}</p>@enderror</div>
                <button class="button button-secondary" type="submit">Update status</button>
            </form>
            <p class="status-note">Status changes are recorded in the member audit history.</p>
        </section>
    </div>
    <section class="panel audit-panel" aria-labelledby="audit-title">
        <div class="panel-heading"><div><h2 id="audit-title">Record history</h2><p class="muted">Recent changes to this member record</p></div></div>
        @if($auditHistory->isEmpty())
            <div class="empty-state"><strong>No record history yet</strong><p>Member registration and later changes will appear here.</p></div>
        @else
            <div class="table-scroll"><table class="data-table audit-table"><thead><tr><th scope="col">Date and time</th><th scope="col">Action</th><th scope="col">Changed by</th><th scope="col">Details</th></tr></thead><tbody>
                @foreach($auditHistory as $event)
                    <tr><td>{{ $event->created_at?->timezone('Africa/Nairobi')->format('d M Y, H:i') }}</td><td>{{ str($event->action)->replace('.', ' ')->headline() }}</td><td>{{ $event->user?->name ?? 'System' }}</td><td>@if($event->action === 'member.status_changed')Status: {{ ucfirst($event->details['from'] ?? '—') }} → {{ ucfirst($event->details['to'] ?? '—') }}@elseif(!empty($event->details['fields'])){{ implode(', ', $event->details['fields']) }}@else—@endif</td></tr>
                @endforeach
            </tbody></table></div>
        @endif
    </section>
@endsection
