@extends('layouts.app')

@section('title', 'Bulk CSV Import')

@section('content')
    <div class="page-heading"><div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>Bulk CSV import</h1><p class="muted">Upload, validate and review a file before importing any member records.</p></div><a class="button button-secondary" href="{{ route('members.index') }}">Back to members</a></div>
    @include('members._bulk-operations')
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    <section class="panel import-workflow" aria-label="Import workflow"><span class="workflow-active">1 Upload CSV</span><span>2 Validate</span><span>3 Review results</span><span>4 Import valid records</span><span>5 Error report</span></section>
    <section class="panel import-panel"><div class="panel-heading"><div><h2>Upload member register</h2><p class="muted">CSV only, maximum 10 MB and 5,000 data rows.</p></div></div>
        <p class="field-help">Required columns: <code>member_number, full_name, national_id, phone, joined_at</code>. Optional: <code>email, date_of_birth, gender, residence, status</code>. Leave optional cells blank to omit them.</p>
        <form method="POST" enctype="multipart/form-data" action="{{ route('members.import.store') }}" class="import-upload">@csrf
            <div class="field"><label for="csv">CSV file</label><input id="csv" name="csv" type="file" accept=".csv,text/csv" required></div>
            <button class="button button-primary" type="submit">Upload and validate</button>
        </form>
    </section>
    <section class="panel"><div class="panel-heading"><div><h2>Recent import batches</h2><p class="muted">Your recent staged imports and outcomes.</p></div></div>
        @if($batches->isEmpty())<div class="empty-state"><strong>No imports yet</strong><p>Uploaded CSV batches will appear here.</p></div>
        @else<div class="table-scroll"><table class="data-table"><thead><tr><th>File</th><th>Date</th><th>Status</th><th>Rows</th><th>Imported</th><th></th></tr></thead><tbody>@foreach($batches as $batch)<tr><td>{{ $batch->original_filename }}</td><td>{{ $batch->created_at?->format('d M Y H:i') }}</td><td><span class="status-badge status-{{ $batch->status === 'completed' ? 'active' : 'inactive' }}">{{ ucfirst($batch->status) }}</span></td><td>{{ $batch->total_rows }}</td><td>{{ $batch->imported_rows }}</td><td><a class="button button-secondary button-small" href="{{ route('members.import.show', $batch) }}">Review</a></td></tr>@endforeach</tbody></table></div>@endif
    </section>
@endsection
