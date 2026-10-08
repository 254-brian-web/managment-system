@extends('layouts.app')

@section('title', 'Register Member')

@section('content')
    <div class="page-heading"><div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>Register member</h1><p class="muted">Enter the member's identity and contact information.</p></div><a class="button button-secondary" href="{{ route('members.index') }}">Back to members</a></div>
    @if($errors->any())<div class="alert alert-error" role="alert">Please correct the highlighted fields and try again.</div>@endif
    <section class="panel member-form-panel"><form method="POST" action="{{ route('members.store') }}">@csrf @include('members._form', ['submitLabel' => 'Save member', 'member' => null])</form></section>
@endsection
