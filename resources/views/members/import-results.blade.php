@extends('layouts.app')

@section('title', 'Import Results')

@section('content')
    <div class="page-heading"><div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>Import results</h1><p class="muted">{{ $batch->original_filename }} · uploaded {{ $batch->created_at?->format('d M Y H:i') }}</p></div><a class="button button-secondary" href="{{ route('members.import') }}">Back to imports</a></div>
    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif
    <section class="panel import-workflow"><span class="workflow-done">1 Upload CSV</span><span class="workflow-done">2 Validate</span><span class="workflow-active">3 Review results</span><span class="{{ $batch->status === 'completed' ? 'workflow-done' : '' }}">4 Import valid records</span><span>5 Error report</span></section>
    <div class="stat-grid import-stats"><article class="stat-card"><div><small>Total rows</small><strong>{{ $batch->total_rows }}</strong></div></article><article class="stat-card"><div><small>Valid</small><strong>{{ $batch->valid_rows }}</strong></div></article><article class="stat-card"><div><small>Duplicates</small><strong>{{ $batch->duplicate_rows }}</strong></div></article><article class="stat-card"><div><small>Invalid</small><strong>{{ $batch->invalid_rows }}</strong></div></article></div>
    @if($batch->status === 'validated')
        <section class="panel confirm-import"><div><h2>Ready to import {{ $batch->valid_rows }} valid {{ \Illuminate\Support\Str::plural('record', $batch->valid_rows) }}</h2><p class="muted">Duplicates and invalid rows will be skipped and listed in the report.</p></div><form method="POST" action="{{ route('members.import.confirm', $batch) }}">@csrf<button class="button button-primary" type="submit">Import valid records</button></form></section>
    @elseif($batch->status === 'expired')
        <section class="panel"><div class="alert alert-error" role="status">This staged import expired after 30 days. Upload the CSV again to continue.</div></section>
    @else
        <section class="panel"><div class="panel-heading"><div><h2>Final import summary</h2><p class="muted">{{ $batch->imported_rows }} records were imported.</p></div></div><div class="alert alert-success" role="status">Batch completed {{ $batch->completed_at?->format('d M Y H:i') }}. No further import action is available.</div></section>
    @endif
    <section class="panel"><div class="panel-heading"><div><h2>Error report</h2><p class="muted">Row numbers refer to the source file, including the header row.</p></div></div>
        @php($issues = collect($batch->summary['results'] ?? [])->where('status', '!=', 'valid'))
        @if($issues->isEmpty())<div class="empty-state"><strong>No row issues found</strong><p>All records passed validation and duplicate checks.</p></div>
        @else<div class="table-scroll"><table class="data-table"><thead><tr><th>CSV row</th><th>Result</th><th>Details</th></tr></thead><tbody>@foreach($issues as $issue)<tr><td>{{ $issue['row'] }}</td><td><span class="status-badge status-{{ $issue['status'] === 'duplicate' ? 'inactive' : 'suspended' }}">{{ ucfirst($issue['status']) }}</span></td><td>{{ implode(' ', $issue['errors'] ?? []) }}</td></tr>@endforeach</tbody></table></div>@endif
    </section>
@endsection
