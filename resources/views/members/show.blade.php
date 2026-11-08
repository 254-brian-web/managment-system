@extends('layouts.app')

@section('title', 'Member Profile')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBER PROFILE</div><h1>{{ $member->full_name }}</h1><p class="muted">Member number {{ $member->member_number }}</p></div>
        <div class="heading-actions"><a class="button button-secondary" href="{{ route('members.index') }}">Back to members</a><a class="button button-primary" href="{{ route('members.edit', $member) }}">Edit member</a></div>
    </div>
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if(session('error'))<div class="alert alert-error" role="alert">{{ session('error') }}</div>@endif
    <div class="member-profile-layout">
        <div class="member-profile-column">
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
            <section class="panel" aria-labelledby="member-qr-title">
                <div class="panel-heading"><div><h2 id="member-qr-title">Membership QR code</h2><p class="muted">Opens a secure membership verification page.</p></div></div>
                @if($member->qrCode && ! $member->qrCode->revoked_at)
                    <div class="qr-card"><img src="{{ route('members.qr.show', $member) }}" alt="Private membership QR code for {{ $member->full_name }}"><p>Generated {{ $member->qrCode->generated_at?->format('d M Y') }}</p></div>
                    <a class="button button-secondary button-small" href="{{ route('members.qr.show', $member) }}" target="_blank" rel="noopener noreferrer">Open fresh QR image</a>
                    @can('revokeQrCode', $member)
                        <form class="qr-revoke-form" method="POST" action="{{ route('members.qr.revoke', $member) }}" data-confirm="Revoke this membership QR code? It will no longer verify and cannot be reactivated.">
                            @csrf
                            <button class="button button-quiet button-small" type="submit">Revoke QR Code</button>
                        </form>
                        <script src="{{ asset('js/qr-revoke-confirm.js') }}" defer></script>
                    @endcan
                @elseif($member->qrCode?->revoked_at)
                    <p class="muted">This QR code has been revoked and cannot be reactivated. Generate a replacement to issue a new code.</p>
                    @can('generateQrCode', $member)
                        <form class="qr-revoke-form" method="POST" action="{{ route('members.qr.replace', $member) }}" data-confirm="Generate a replacement QR code? The revoked code will remain invalid.">
                            @csrf
                            <button class="button button-primary" type="submit">Generate New QR Code</button>
                        </form>
                        <script src="{{ asset('js/qr-revoke-confirm.js') }}" defer></script>
                    @endcan
                @else
                    <p class="muted">No QR code has been generated for this record.</p>
                    @can('generateQrCode', $member)
                        <form method="POST" action="{{ route('members.qr.generate', $member) }}">@csrf<button class="button button-secondary" type="submit">Generate QR code</button></form>
                    @endcan
                @endif
                <div class="member-card-preview"><strong>Unity SACCO</strong><span>{{ $member->full_name }}</span><small>{{ $member->member_number }} · {{ ucfirst($member->status) }}</small></div>
                @if($member->qrCode && ! $member->qrCode->revoked_at)
                    <a class="button button-secondary button-small membership-card-link" href="{{ route('members.card.show', $member) }}">View, print or download membership card</a>
                @endif
            </section>
        </div>
        <div class="member-profile-column">
            <section class="panel status-panel" aria-labelledby="status-title">
                <div class="panel-heading"><div><h2 id="status-title">Membership status</h2><p class="muted">Change the member's current standing.</p></div></div>
                <form method="POST" action="{{ route('members.status', $member) }}" class="status-form">@csrf @method('PATCH')
                    <div class="field"><label for="member-status">Status</label><select id="member-status" name="status"><option value="active" @selected($member->status === 'active')>Active</option><option value="inactive" @selected($member->status === 'inactive')>Inactive</option></select>@error('status')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <button class="button button-secondary" type="submit">Update status</button>
                </form>
                <p class="status-note">Status changes are recorded in the member audit history.</p>
            </section>
            <section class="panel" aria-labelledby="member-documents-title">
                <div class="panel-heading"><div><h2 id="member-documents-title">Member documents</h2><p class="muted">Private files available to authorized staff.</p></div></div>
                @if($member->documents->isEmpty())<div class="empty-state"><strong>No documents uploaded</strong><p>Upload a PDF, JPG or PNG file up to 5 MB.</p></div>
                @else
                    <div class="table-scroll document-list-scroll"><table class="data-table documents-table"><thead><tr><th>Document</th><th>Category</th><th>Uploaded</th><th>Size</th><th>Actions</th></tr></thead><tbody>
                        @foreach($member->documents as $document)<tr><td data-label="Document">{{ $document->original_name }}</td><td data-label="Category">{{ ucfirst($document->category ?: 'other') }}</td><td data-label="Uploaded">{{ $document->created_at?->format('d M Y') }}</td><td data-label="Size">{{ number_format($document->size_bytes / 1024) }} KB</td><td class="document-actions" data-label="Actions">@if(in_array(strtolower(pathinfo($document->storage_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true))<a class="button button-secondary button-small" href="{{ route('members.documents.preview', [$member, $document]) }}" target="_blank" rel="noopener noreferrer">Preview image</a>@endif<a class="button button-secondary button-small" href="{{ route('members.documents.download', [$member, $document]) }}">Download</a>@can('deleteDocument', $member)<form class="inline-form" method="POST" action="{{ route('members.documents.destroy', [$member, $document]) }}" data-confirm="Delete this document permanently? This cannot be undone.">@csrf @method('DELETE')<button class="button button-quiet button-small" type="submit">Delete</button></form>@endcan</td></tr>@endforeach
                    </tbody></table></div>
                @endif
                <form class="document-upload" method="POST" enctype="multipart/form-data" action="{{ route('members.documents.store', $member) }}">@csrf
                    <div class="field"><label for="document">Upload a document</label><input id="document" name="document" type="file" accept=".pdf,.jpg,.jpeg,.png" required>@error('document')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <div class="field"><label for="category">Category</label><select id="category" name="category"><option value="other">Other</option><option value="identity">Identity</option><option value="application">Application</option><option value="photo">Photo</option></select>@error('category')<p class="field-error">{{ $message }}</p>@enderror</div>
                    <button class="button button-primary" type="submit">Upload securely</button>
                </form>
            </section>
        </div>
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
