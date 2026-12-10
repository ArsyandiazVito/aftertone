@extends('layouts.app')
@section('title', 'Settings')
@section('nav', 'settings')
@section('page_class', 'page--settings')

@section('content')
<header class="page-head">
    <p class="eyebrow">Settings</p>
    <h1 class="display">Tune it to <em>you.</em></h1>
</header>

<div class="settings">
    <nav class="settings__nav" aria-label="Settings sections">
        <a href="#profile">Profile</a>
        <a href="#appearance">Appearance</a>
        <a href="#playback">Playback</a>
        <a href="#privacy">Privacy</a>
        <a href="#security">Password</a>
        <a href="#danger">Delete account</a>
    </nav>

    <div class="settings__body">
        {{-- Profile --}}
        <section class="panel" id="profile">
            <h2 class="panel__title">Profile</h2>
            <form method="POST" action="{{ route('settings.profile') }}" enctype="multipart/form-data" class="form">
                @csrf @method('PUT')
                <div class="profile-row">
                    <label class="avatar-picker" title="Change profile picture">
                        @if ($user->avatarUrl())
                            <img src="{{ $user->avatarUrl() }}" alt="" class="avatar avatar--xl" data-preview-img>
                        @else
                            <span class="avatar avatar--xl avatar--initials" data-preview-img>{{ $user->initials() }}</span>
                        @endif
                        <span class="avatar-picker__hint">@icon('image')</span>
                        <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" data-preview-input>
                    </label>
                    <div class="grow">
                        <label class="field @error('name') has-error @enderror">
                            <span class="field__label">Display name</span>
                            <input type="text" name="name" value="{{ old('name', $user->name) }}" maxlength="80" required>
                            @error('name')<span class="field__error">{{ $message }}</span>@enderror
                        </label>
                        <label class="field @error('email') has-error @enderror">
                            <span class="field__label">Email</span>
                            <input type="email" name="email" value="{{ old('email', $user->email) }}" required>
                            @error('email')<span class="field__error">{{ $message }}</span>@enderror
                            @if (config('aftertone.require_email_verification') && ! $user->hasVerifiedEmail())
                                <span class="field__hint">Not verified yet — check your inbox.</span>
                            @endif
                        </label>
                        @error('avatar')<span class="field__error">{{ $message }}</span>@enderror
                        @if ($user->avatar_path)
                            <label class="check"><input type="checkbox" name="remove_avatar" value="1"><span class="check__box">@icon('check')</span><span>Remove profile picture</span></label>
                        @endif
                    </div>
                </div>
                <div class="form__actions"><button class="btn btn--primary" type="submit">Save profile</button></div>
            </form>
        </section>

        {{-- Preferences --}}
        <form method="POST" action="{{ route('settings.preferences') }}" class="form" data-prefs-form>
            @csrf @method('PUT')
            <section class="panel" id="appearance">
                <h2 class="panel__title">Appearance</h2>
                <fieldset class="field">
                    <legend class="field__label">Theme</legend>
                    <div class="radio-cards">
                        <label class="radio-card"><input type="radio" name="theme" value="obsidian" @checked($prefs['theme'] === 'obsidian')><span class="radio-card__swatch" style="background:#09090F"></span><span>Obsidian</span></label>
                        <label class="radio-card"><input type="radio" name="theme" value="oled" @checked($prefs['theme'] === 'oled')><span class="radio-card__swatch" style="background:#000"></span><span>True black (OLED)</span></label>
                    </div>
                </fieldset>
                <fieldset class="field">
                    <legend class="field__label">Accent colour</legend>
                    <div class="swatches">
                        @foreach ($accents as $key => $hex)
                            <label class="swatch" title="{{ ucfirst($key) }}">
                                <input type="radio" name="accent" value="{{ $key }}" @checked($prefs['accent'] === $key)>
                                <span style="--c: {{ $hex }}"></span>
                                <em>{{ ucfirst($key) }}</em>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="switch"><input type="checkbox" name="motion" value="reduced" @checked($prefs['motion'] === 'reduced')><span class="switch__ui"></span><span>Reduce motion <em class="muted">— fewer animations, no visualizer</em></span></label>
                <label class="switch"><input type="checkbox" name="bg_video" value="1" @checked($prefs['bg_video'])><span class="switch__ui"></span><span>Cinematic background videos on Home and Search</span></label>
                <label class="switch"><input type="checkbox" name="visualizer" value="1" @checked($prefs['visualizer'])><span class="switch__ui"></span><span>Audio visualizer in Now Playing <em class="muted">— reacts to the real signal</em></span></label>
            </section>

            <section class="panel" id="playback">
                <h2 class="panel__title">Playback</h2>
                <label class="field">
                    <span class="field__label field__label--row">Default volume <output class="mono" data-range-out>{{ $prefs['default_volume'] }}%</output></span>
                    <input type="range" name="default_volume" min="0" max="100" step="1" value="{{ $prefs['default_volume'] }}" class="range" data-range>
                    <span class="field__hint">Used when nothing has been played yet on a new device.</span>
                </label>
                <label class="switch"><input type="checkbox" name="autoplay_next" value="1" @checked($prefs['autoplay_next'])><span class="switch__ui"></span><span>Autoplay the next song in the queue</span></label>
            </section>

            <section class="panel" id="privacy">
                <h2 class="panel__title">Privacy</h2>
                <label class="switch"><input type="checkbox" name="history_paused" value="1" @checked($prefs['history_paused'])><span class="switch__ui"></span><span>Pause listening history <em class="muted">— new plays are not recorded or used for recommendations</em></span></label>
                <p class="field__hint">{{ Html::plural($listenCount, 'listening session') }} stored.</p>
            </section>
            <div class="form__actions form__actions--sticky"><button class="btn btn--primary" type="submit">Save preferences</button></div>
        </form>

        <section class="panel">
            <h2 class="panel__title">History</h2>
            <p class="muted">Removes every listening session and search from your account. Stats and Rewind start over.</p>
            <form method="POST" action="{{ route('settings.history.clear') }}" data-confirm="Clear all listening and search history? This cannot be undone.">
                @csrf
                <button class="btn btn--outline" type="submit">@icon('trash') Clear listening history</button>
            </form>
        </section>

        <section class="panel" id="security">
            <h2 class="panel__title">Change password</h2>
            <form method="POST" action="{{ route('settings.password') }}" class="form">
                @csrf @method('PUT')
                <label class="field @error('current_password', 'password') has-error @enderror">
                    <span class="field__label">Current password</span>
                    <input type="password" name="current_password" autocomplete="current-password" required>
                    @error('current_password', 'password')<span class="field__error">{{ $message }}</span>@enderror
                </label>
                <div class="form__row">
                    <label class="field @error('password', 'password') has-error @enderror">
                        <span class="field__label">New password</span>
                        <input type="password" name="password" autocomplete="new-password" required>
                        @error('password', 'password')<span class="field__error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field">
                        <span class="field__label">Confirm new password</span>
                        <input type="password" name="password_confirmation" autocomplete="new-password" required>
                    </label>
                </div>
                <div class="form__actions"><button class="btn btn--primary" type="submit">Update password</button></div>
            </form>
        </section>

        <section class="panel panel--danger" id="danger">
            <h2 class="panel__title">Delete account</h2>
            <p class="muted">Deletes your profile, playlists, likes and history permanently. Music in the library is not affected.</p>
            <form method="POST" action="{{ route('settings.destroy') }}" class="form" data-full>
                @csrf @method('DELETE')
                <div class="form__row">
                    <label class="field @error('password', 'deletion') has-error @enderror">
                        <span class="field__label">Your password</span>
                        <input type="password" name="password" autocomplete="current-password" required>
                        @error('password', 'deletion')<span class="field__error">{{ $message }}</span>@enderror
                    </label>
                    <label class="field @error('confirm', 'deletion') has-error @enderror">
                        <span class="field__label">Type DELETE to confirm</span>
                        <input type="text" name="confirm" autocomplete="off" required pattern="DELETE">
                        @error('confirm', 'deletion')<span class="field__error">{{ $message }}</span>@enderror
                    </label>
                </div>
                <div class="form__actions"><button class="btn btn--danger" type="submit">Delete my account</button></div>
            </form>
        </section>
    </div>
</div>
@endsection
