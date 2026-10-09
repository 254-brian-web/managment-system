@extends('layouts.app')

@section('title', 'Membership Card')

@section('content')
    <div class="page-heading card-page-heading">
        <div><div class="eyebrow">UNITY SACCO · MEMBERSHIP CARD</div><h1>Membership card</h1><p class="muted">For {{ $member->full_name ?: 'Name unavailable' }} · Member {{ $member->member_number }}</p></div>
        <div class="heading-actions card-screen-actions">
            <a class="button button-secondary" href="{{ route('members.show', $member) }}">Back to member</a>
            @if($hasActiveQr)
                <a class="button button-secondary" href="{{ route('members.card.download', $member) }}">Download SVG</a>
                <button class="button button-primary" type="button" data-print-card>Print card</button>
            @endif
        </div>
    </div>

    <section class="membership-card-page" aria-label="Membership card preview">
        @if($hasActiveQr)
            <article class="membership-card-print" aria-label="Unity SACCO membership card">
                <div class="membership-card-brand"><span class="membership-card-mark" aria-hidden="true">U</span><span>UNITY SACCO</span></div>
                <div class="membership-card-copy">
                    <h2>{{ $member->full_name ?: 'Name unavailable' }}</h2>
                    <p><span>MEMBER NUMBER</span><strong>{{ $member->member_number }}</strong></p>
                    <p><span>STATUS</span><strong class="membership-card-status status-{{ $member->status }}">{{ ucfirst($member->status) }}</strong></p>
                </div>
                <div class="membership-card-qr"><img src="{{ route('members.qr.show', $member) }}" alt="QR code for secure membership verification"></div>
            </article>
        @else
            <div class="panel card-unavailable" role="status">
                <h2>Card QR code unavailable</h2>
                <p class="muted">This member has no active QR code. An authorized staff member can issue or replace one from the member profile.</p>
            </div>
        @endif
    </section>
@endsection
