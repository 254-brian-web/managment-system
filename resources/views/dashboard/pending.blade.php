@extends('layouts.pending')

@section('title', 'Account pending approval')

@section('content')
    <section class="panel pending-panel">
        <span class="stat-icon icon-amber">◷</span>
        <div class="eyebrow">ACCOUNT STATUS</div>
        <h1>Your account is awaiting approval</h1>
        <p class="muted">A Unity SACCO administrator must approve your staff account before you can access member records. You can sign out and return after approval.</p>
    </section>
@endsection
