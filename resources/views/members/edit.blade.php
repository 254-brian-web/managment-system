@extends('layouts.app')

@section('title', 'Edit Member')

@section('content')
    <div class="page-heading"><div><div class="eyebrow">UNITY SACCO · MEMBERSHIP</div><h1>Edit member</h1><p class="muted">Update the details for {{ $member->full_name }}.</p></div><a class="button button-secondary" href="{{ route('members.show', $member) }}">Cancel</a></div>
    @if($errors->any())<div class="alert alert-error" role="alert">Please correct the highlighted fields and try again.</div>@endif
    <section class="panel member-form-panel"><form method="POST" action="{{ route('members.update', $member) }}">@csrf @method('PUT') @include('members._form', ['submitLabel' => 'Save changes', 'member' => $member])</form></section>
@endsection
