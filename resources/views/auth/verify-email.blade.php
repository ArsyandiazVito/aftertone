@extends('layouts.auth')
@section('title', 'Verify your email')
@section('variant', 'register')
@section('eyebrow', 'One more step')
@section('headline')Check your<br><em>inbox.</em>@endsection

@section('content')
    <h2 class="auth__title">Verify your email</h2>
    <p class="auth__sub">We sent a verification link to <strong>{{ auth()->user()->email }}</strong>. Click it to start listening.</p>
    @error('email')<div class="notice notice--error">@icon('alert'){{ $message }}</div>@enderror
    <form method="POST" action="{{ route('verification.send') }}" class="form" data-loading>
        @csrf
        <button type="submit" class="btn btn--primary btn--block btn--lg"><span class="btn__label">Resend verification email</span><span class="btn__spinner" aria-hidden="true"></span></button>
    </form>
    <form method="POST" action="{{ route('logout') }}" class="auth__switch">
        @csrf
        <button type="submit" class="link-btn">Sign out</button>
    </form>
@endsection
