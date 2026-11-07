@extends('layouts.app')

@section('title', 'Account Settings')

@section('content')
    <div class="page-heading">
        <div><div class="eyebrow">UNITY SACCO · ACCOUNT</div><h1>Account Settings</h1><p class="muted">Update your administrator email address or password.</p></div>
    </div>

    @if(session('status'))<div class="alert alert-success" role="status">{{ session('status') }}</div>@endif

    <section class="panel" aria-labelledby="email-settings-title">
        <div class="panel-heading"><div><h2 id="email-settings-title">Email address</h2><p class="muted">This address is used when you sign in with email and for password recovery.</p></div></div>
        @if($errors->has('email'))<div class="alert alert-error" role="alert">{{ $errors->first('email') }}</div>@endif
        <form method="POST" action="{{ route('admin.account.settings.email') }}" class="form-stack">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="email">Email address</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" autocomplete="email" maxlength="255" required aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}">
            </div>
            <button class="button button-primary" type="submit">Update email address</button>
        </form>
    </section>

    <section class="panel" aria-labelledby="password-settings-title">
        <div class="panel-heading"><div><h2 id="password-settings-title">Change password</h2><p class="muted">Confirm your current password before choosing a new one.</p></div></div>
        @if($errors->has('current_password') || $errors->has('password'))<div class="alert alert-error" role="alert">{{ $errors->first('current_password') ?: $errors->first('password') }}</div>@endif
        <form method="POST" action="{{ route('admin.account.settings.password') }}" class="form-stack">
            @csrf
            @method('PUT')
            <div class="field">
                <label for="current_password">Current password</label>
                <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
                @error('current_password')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="password">New password</label>
                <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" maxlength="200" required>
                <small class="field-help">Use at least 10 characters.</small>
                @error('password')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" maxlength="200" required>
            </div>
            <button class="button button-primary" type="submit">Update password</button>
        </form>
    </section>
@endsection
