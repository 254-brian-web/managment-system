@extends('layouts.app')

@section('title', 'Duplicate Review')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">MEMBER RECORDS</p>
        <h1>Duplicate Review</h1>
        <p class="muted">Review possible duplicate matches. Marking a match as reviewed records your name and review time; it does not change either member record.</p>
    </div>
    <div class="heading-actions">
        <a class="button button-secondary" href="{{ route('members.intelligence') }}">Member Intelligence</a>
    </div>
</div>

@if(session('status'))
    <div class="alert alert-success" role="status">{{ session('status') }}</div>
@endif

<section class="panel">
    @if($matches === [])
        <div class="empty-state"><strong>No possible duplicate matches found</strong><p>Matches will appear here when the current member records meet an existing duplicate detection rule.</p></div>
    @else
        <div class="table-scroll">
            <table class="data-table">
                <thead><tr><th>Match type</th><th>First member</th><th>Second member</th><th>Review</th></tr></thead>
                <tbody>
                    @foreach($matches as $match)
                        <tr>
                            <td>{{ str($match['matchType'])->replace('_', ' ')->title() }}</td>
                            <td>{{ $match['memberOne']->full_name ?: 'Name missing' }}<br><small>{{ $match['memberOne']->member_number ?: 'Member number missing' }}</small></td>
                            <td>{{ $match['memberTwo']->full_name ?: 'Name missing' }}<br><small>{{ $match['memberTwo']->member_number ?: 'Member number missing' }}</small></td>
                            <td>
                                @if($match['review']?->status === 'reviewed')
                                    <span class="status-badge status-active">Reviewed</span>
                                    <small>by {{ $match['review']->resolver?->name ?? 'Former user' }} · {{ $match['review']->resolved_at?->format('d M Y H:i') }}</small>
                                @else
                                    <form method="POST" action="{{ route('members.duplicate-review.mark-reviewed', [$match['memberOne'], $match['memberTwo'], $match['matchType']]) }}">
                                        @csrf
                                        <button class="button button-secondary button-small" type="submit">Mark reviewed</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
@endsection
