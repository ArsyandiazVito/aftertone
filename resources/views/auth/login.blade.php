@extends('layouts.auth')
@section('title', 'Sign in')
@section('variant', 'login')
@section('eyebrow', 'The Midnight Frequency')
@section('headline')Your music,<br><em>still playing</em><br>after midnight.@endsection
@section('frequency', '00:00 · Side A')

@section('content')
    <h2 class="auth__title">Welcome back</h2>
    <p class="auth__sub">Sign in to pick up exactly where the last song left off.</p>

    <form method="POST" action="{{ url('/login') }}" class="form" data-loading novalidate>
        @csrf
        <label class="field @error('email') has-error @enderror">
            <span class="field__label">Email</span>
            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required autofocus aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" aria-describedby="email-error">
            @error('email')<span class="field__error" id="email-error">{{ $message }}</span>@enderror
        </label>

        <label class="field @error('password') has-error @enderror">
            <span class="field__label field__label--row">Password <a href="{{ route('password.request') }}" class="link-quiet">Forgot password?</a></span>
            <span class="field__pw">
                <input type="password" name="password" autocomplete="current-password" required aria-describedby="password-error">
                <button type="button" class="field__reveal" data-toggle-password aria-pressed="false">Show</button>
            </span>
            @error('password')<span class="field__error" id="password-error">{{ $message }}</span>@enderror
        </label>

        <label class="check">
            <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
            <span class="check__box">@icon('check')</span>
            <span>Keep me signed in on this device</span>
        </label>

        <button type="submit" class="btn btn--primary btn--block btn--lg">
            <span class="btn__label">Sign in</span><span class="btn__spinner" aria-hidden="true"></span>
        </button>
    </form>

    <p class="auth__switch">New to AFTERTONE? <a href="{{ route('register') }}">Create an account</a></p>
@endsection
