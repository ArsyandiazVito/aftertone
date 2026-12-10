@extends('layouts.auth')
@section('title', 'Forgot password')
@section('eyebrow', 'Lost signal')
@section('headline')Let's find your<br><em>frequency</em> again.@endsection

@section('content')
    <h2 class="auth__title">Reset your password</h2>
    <p class="auth__sub">Enter your account email and we'll send you a link to choose a new password.</p>
    <form method="POST" action="{{ route('password.email') }}" class="form" data-loading novalidate>
        @csrf
        <label class="field @error('email') has-error @enderror">
            <span class="field__label">Email</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus>
            @error('email')<span class="field__error">{{ $message }}</span>@enderror
        </label>
        <button type="submit" class="btn btn--primary btn--block btn--lg"><span class="btn__label">Send reset link</span><span class="btn__spinner" aria-hidden="true"></span></button>
    </form>
    <p class="auth__switch"><a href="{{ route('login') }}">← Back to sign in</a></p>
@endsection
