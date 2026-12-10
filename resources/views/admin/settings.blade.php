@extends('layouts.app')
@section('title', 'Site settings · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Site settings'])

<form method="POST" action="{{ route('admin.settings.update') }}" class="form">
    @csrf @method('PUT')
    <section class="panel">
        <h2 class="panel__title">Homepage</h2>
        <label class="field"><span class="field__label">Featured album (hero)</span>
            <select name="featured_album_id">
                <option value="">Automatic — newest album</option>
                @foreach ($albums as $a)
                    <option value="{{ $a->id }}" @selected((string) $featuredAlbum === (string) $a->id)>{{ $a->title }} — {{ $a->artist?->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="field"><span class="field__label">Hero tagline <em>(optional)</em></span>
            <input type="text" name="hero_tagline" value="{{ $tagline }}" maxlength="160" placeholder="A line shown under the featured album"></label>
        <fieldset class="field">
            <legend class="field__label">Featured artists <em>(empty = most played)</em></legend>
            <div class="check-grid">
                @foreach ($artists as $artist)
                    <label class="check"><input type="checkbox" name="featured_artist_ids[]" value="{{ $artist->id }}" @checked(in_array((string) $artist->id, $featuredArtists, true))><span class="check__box">@icon('check')</span><span>{{ $artist->name }}</span></label>
                @endforeach
            </div>
        </fieldset>
    </section>
    <section class="panel">
        <h2 class="panel__title">Accounts</h2>
        <label class="switch"><input type="checkbox" name="allow_registration" value="1" @checked($registration)><span class="switch__ui"></span><span>Allow new people to register</span></label>
        <p class="field__hint">Email verification is controlled by <code>AFTERTONE_REQUIRE_EMAIL_VERIFICATION</code> in <code>.env</code> (needs working SMTP).</p>
    </section>
    <section class="panel" id="youtube">
        <h2 class="panel__title">YouTube</h2>
        <p class="muted">Listeners can search YouTube from the Search page and play videos in the official YouTube player (shown on screen, as YouTube requires). Played, liked or saved videos become normal songs in AFTERTONE — likes, playlists, history and stats all work. Audio is never downloaded to this server.</p>
        <label class="switch"><input type="checkbox" name="youtube_enabled" value="1" @checked($youtubeEnabled)><span class="switch__ui"></span><span>Enable YouTube</span></label>
        <label class="field @error('youtube_api_key') has-error @enderror">
            <span class="field__label field__label--row">YouTube Data API v3 key
                @if ($youtubeKeySet)<span class="tag tag--ok">configured{{ $youtubeKeyFromEnv ? ' in .env' : '' }}</span>@else<span class="tag tag--warn">not set — only pasted links work</span>@endif
            </span>
            <input type="password" name="youtube_api_key" autocomplete="off" placeholder="{{ $youtubeKeySet ? 'Leave empty to keep the current key' : 'AIza…' }}" @disabled($youtubeKeyFromEnv)>
            @error('youtube_api_key')<span class="field__error">{{ $message }}</span>@enderror
            <span class="field__hint">Google Cloud Console → create a project → enable <strong>YouTube Data API v3</strong> → Credentials → Create API key (restrict it to that API). Each search uses 100 of the 10,000 free daily quota units; results are cached for 24 hours.</span>
        </label>
        @if ($youtubeKeySet && ! $youtubeKeyFromEnv)
            <label class="check"><input type="checkbox" name="remove_youtube_key" value="1"><span class="check__box">@icon('check')</span><span>Remove the saved key</span></label>
        @endif
    </section>
    <div class="form__actions"><button class="btn btn--primary" type="submit">Save settings</button></div>
</form>
@endsection
