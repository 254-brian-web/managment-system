@extends('layouts.app')

@section('title', 'Edit Staff Account')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">ADMINISTRATION · STAFF</div><h1>Edit staff account</h1><p class="muted">Update contact details for {{ $user->name }}.</p></div>
        <a class="button button-secondary" href="{{ route('admin.staff.show', $user) }}">Back to staff profile</a>
    </div>

    <section class="panel">
        <form method="POST" action="{{ route('admin.staff.update', $user) }}" class="form-stack">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="staff-name">Full name</label>
                <input id="staff-name" name="name" type="text" maxlength="150" value="{{ old('name', $user->name) }}" required autocomplete="name">
                @error('name')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="staff-email">Email Address</label>
                <input id="staff-email" name="email" type="email" maxlength="255" value="{{ old('email', $user->email) }}" required autocomplete="email">
                @error('email')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="staff-phone">Phone number</label>
                <input id="staff-phone" name="phone" type="tel" maxlength="13" value="{{ old('phone', $user->phone) }}" required autocomplete="tel">
                @error('phone')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <p class="muted">Role: Staff. Role, approval, and account status are managed separately.</p>
            <div class="button-row">
                <button class="button button-primary" type="submit">Save staff details</button>
                <a class="button button-quiet" href="{{ route('admin.staff.show', $user) }}">Cancel</a>
            </div>
        </form>
    </section>
@endsection
