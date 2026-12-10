@extends('layouts.auth')
@section('title', 'Choose a new password')
@section('eyebrow', 'Retuning')
@section('headline')A fresh<br><em>start.</em>@endsection

@section('content')
    <h2 class="auth__title">Choose a new password</h2>
    <form method="POST" action="{{ route('password.store') }}" class="form" data-loading novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <label class="field @error('email') has-error @enderror">
            <span class="field__label">Email</span>
            <input type="email" name="email" value="{{ old('email', $email) }}" autocomplete="email" required>
            @error('email')<span class="field__error">{{ $message }}</span>@enderror
        </label>
        <label class="field @error('password') has-error @enderror">
            <span class="field__label">New password</span>
            <span class="field__pw">
                <input type="password" name="password" autocomplete="new-password" required autofocus>
                <button type="button" class="field__reveal" data-toggle-password aria-pressed="false">Show</button>
            </span>
            @error('password')<span class="field__error">{{ $message }}</span>@enderror
        </label>
        <label class="field">
            <span class="field__label">Confirm new password</span>
            <input type="password" name="password_confirmation" autocomplete="new-password" required>
        </label>
        <button type="submit" class="btn btn--primary btn--block btn--lg"><span class="btn__label">Reset password</span><span class="btn__spinner" aria-hidden="true"></span></button>
    </form>
@endsection
