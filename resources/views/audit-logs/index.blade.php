@extends('layouts.app')

@section('title', 'Audit Logs')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · OVERSIGHT</div><h1>Audit Logs</h1><p class="muted">Read-only history of recorded system events.</p></div>
    </div>

    <section class="panel">
        <form method="GET" action="{{ route('audit-logs.index') }}" class="filter-bar" aria-label="Filter audit logs">
            <div class="field"><label for="actor">Actor</label><input id="actor" name="actor" value="{{ $filters['actor'] ?? '' }}" maxlength="100"></div>
            <div class="field"><label for="action">Event/action</label><input id="action" name="action" value="{{ $filters['action'] ?? '' }}" maxlength="80"></div>
            <div class="field"><label for="entity">Entity</label><select id="entity" name="entity"><option value="">All entities</option>@foreach(['member' => 'Member', 'user' => 'User', 'import_batch' => 'Import batch', 'none' => 'No entity'] as $value => $label)<option value="{{ $value }}" @selected(($filters['entity'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div class="field"><label for="date_from">From</label><input id="date_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"></div>
            <div class="field"><label for="date_to">To</label><input id="date_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"></div>
            <button class="button button-primary" type="submit">Apply filters</button>
            <a class="button button-secondary" href="{{ route('audit-logs.index') }}">Clear</a>
        </form>
        @if($errors->any())<div class="alert alert-error" role="alert">{{ $errors->first() }}</div>@endif
    </section>

    <section class="panel" aria-labelledby="audit-log-list-title">
        <div class="panel-heading"><div><h2 id="audit-log-list-title">Recorded events</h2><p class="muted">{{ number_format($entries->total()) }} matching events</p></div></div>
        @if($entries->isEmpty())
            <div class="empty-state"><strong>No audit events found</strong><p>Try changing or clearing the filters.</p></div>
        @else
            <div class="table-scroll"><table class="data-table"><thead><tr><th scope="col">Date and time</th><th scope="col">Actor</th><th scope="col">Event/action</th><th scope="col">Affected entity</th><th scope="col">Details</th></tr></thead><tbody>
                @foreach($entries as $entry)
                    <tr><td>{{ $entry['created_at']?->timezone('Africa/Nairobi')->format('d M Y H:i:s') }}</td><td>{{ $entry['actor'] }}</td><td>{{ $entry['action'] }}</td><td>{{ $entry['entity'] }}</td><td>{{ $entry['details'] }}</td></tr>
                @endforeach
            </tbody></table></div>
            <div class="pagination-wrap">{{ $entries->links() }}</div>
        @endif
    </section>
@endsection
