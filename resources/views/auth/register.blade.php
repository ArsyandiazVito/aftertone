@extends('layouts.auth')
@section('title', 'Create account')
@section('variant', 'register')
@section('eyebrow', 'A New Frequency')
@section('headline')Tune in to<br>something <em>new.</em>@endsection
@section('frequency', '104.7 MHz · Side B')

@section('content')
    @if (! $open)
        <h2 class="auth__title">Registration closed</h2>
        <p class="auth__sub">New sign-ups are currently turned off by the administrator.</p>
        <a href="{{ route('login') }}" class="btn btn--primary btn--block btn--lg">Back to sign in</a>
    @else
        <h2 class="auth__title">Create your account</h2>
        <p class="auth__sub">Liked songs, playlists and listening history — saved to you.</p>

        <form method="POST" action="{{ url('/register') }}" class="form" data-loading novalidate>
            @csrf
            <label class="field @error('name') has-error @enderror">
                <span class="field__label">Display name</span>
                <input type="text" name="name" value="{{ old('name') }}" maxlength="80" autocomplete="nickname" required autofocus>
                @error('name')<span class="field__error">{{ $message }}</span>@enderror
            </label>
            <label class="field @error('email') has-error @enderror">
                <span class="field__label">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                @error('email')<span class="field__error">{{ $message }}</span>@enderror
            </label>
            <div class="form__row">
                <label class="field @error('password') has-error @enderror">
                    <span class="field__label">Password</span>
                    <span class="field__pw">
                        <input type="password" name="password" autocomplete="new-password" minlength="8" required>
                        <button type="button" class="field__reveal" data-toggle-password aria-pressed="false">Show</button>
                    </span>
                    @error('password')<span class="field__error">{{ $message }}</span>@enderror
                </label>
                <label class="field">
                    <span class="field__label">Confirm</span>
                    <input type="password" name="password_confirmation" autocomplete="new-password" required>
                </label>
            </div>
            <p class="field__hint">At least 8 characters with letters and numbers.</p>
            <label class="check @error('terms') has-error @enderror">
                <input type="checkbox" name="terms" value="1" @checked(old('terms'))>
                <span class="check__box">@icon('check')</span>
                <span>I'll only upload music I have the right to stream.</span>
            </label>
            @error('terms')<span class="field__error">{{ $message }}</span>@enderror

            <button type="submit" class="btn btn--primary btn--block btn--lg">
                <span class="btn__label">Create account</span><span class="btn__spinner" aria-hidden="true"></span>
            </button>
        </form>
    @endif

    <p class="auth__switch">Already listening here? <a href="{{ route('login') }}">Sign in</a></p>
@endsection
