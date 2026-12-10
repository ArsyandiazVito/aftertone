@extends('layouts.app')
@section('title', 'Edit '.$track->title.' · Admin')
@section('nav', 'admin')
@section('page_class', 'page--admin')

@section('content')
@include('admin._nav', ['heading' => 'Edit track'])

@if ($track->needs_review && $track->review_notes)
    <div class="notice notice--warn">@icon('alert')<div><strong>Needs review</strong><br>{!! nl2br(e($track->review_notes)) !!}</div></div>
@endif
@if ($track->duplicateOf)
    <div class="notice">@icon('copy')<div>This file is an alternate version of <a href="{{ route('admin.tracks.edit', $track->duplicateOf) }}">#{{ $track->duplicateOf->id }} {{ $track->duplicateOf->title }}</a> and is hidden from listeners.
        <form method="POST" action="{{ route('admin.tracks.promote', $track) }}" class="inline">@csrf<button class="btn btn--sm btn--outline">Make this the version listeners hear</button></form></div></div>
@endif

<form method="POST" action="{{ route('admin.tracks.update', $track) }}" enctype="multipart/form-data" class="admin-edit">
    @csrf @method('PUT')
    <aside class="admin-edit__side panel">
        <label class="cover-picker">
            @include('partials.cover', ['src' => $track->coverUrl(), 'label' => $track->title, 'seed' => 'al'.$track->album_id])
            <span class="cover-picker__hint">@icon('image') Replace album artwork</span>
            <input type="file" name="artwork" accept="image/jpeg,image/png,image/webp" data-preview-input>
        </label>
        <button type="button" class="btn btn--primary btn--block" data-play-track-json="{{ Html::json($track->toPlayer()) }}" @disabled(! $track->is_playable || ! $fileExists)>@icon('play') Preview</button>
        <dl class="info-list info-list--stack">
            @if ($track->isYoutube())
                <dt>Source</dt><dd><span class="tag">YouTube</span> <a href="{{ $track->youtubeUrl() }}" target="_blank" rel="noopener" class="link-quiet">open on YouTube</a></dd>
                @if (! empty($track->external_meta['title']))<dt>Original title</dt><dd>{{ $track->external_meta['title'] }} <span class="muted">— {{ $track->external_meta['channel'] ?? '' }}</span></dd>@endif
            @else
            <dt>File</dt><dd class="mono break">{{ $track->file_path }} @unless($fileExists)<span class="tag tag--bad">missing</span>@endunless</dd>
            @endif
            <dt>Format</dt><dd>{{ strtoupper($track->format ?? 'unknown') }} · {{ $track->mime }}</dd>
            <dt>Quality</dt><dd>{{ $track->bitrate ? round($track->bitrate / 1000).' kbps' : '—' }}{{ $track->sample_rate ? ' · '.($track->sample_rate / 1000).' kHz' : '' }}</dd>
            <dt>Size</dt><dd>{{ Html::bytes($track->file_size) }}</dd>
            <dt>Duration</dt><dd>{{ Html::duration($track->duration) }}</dd>
            <dt>SHA-1</dt><dd class="mono break">{{ $track->file_hash }}</dd>
            <dt>Plays</dt><dd>{{ $track->play_count }}</dd>
        </dl>
        @if ($alternates->isNotEmpty())
            <h3 class="panel__subtitle">Alternate versions</h3>
            <ul class="plain-list">
                @foreach ($alternates as $alt)
                    <li><a href="{{ route('admin.tracks.edit', $alt) }}">#{{ $alt->id }} · {{ strtoupper($alt->format) }} · {{ Html::bytes($alt->file_size) }}</a></li>
                @endforeach
            </ul>
        @endif
    </aside>

    <div class="admin-edit__main">
        <section class="panel">
            <h2 class="panel__title">Metadata</h2>
            <div class="form">
                <label class="field @error('title') has-error @enderror"><span class="field__label">Title</span>
                    <input type="text" name="title" value="{{ old('title', $track->title) }}" required maxlength="250">
                    @error('title')<span class="field__error">{{ $message }}</span>@enderror</label>
                <label class="field @error('artists') has-error @enderror"><span class="field__label">Artists <em>(comma separated)</em></span>
                    <input type="text" name="artists" value="{{ old('artists', $track->artists->pluck('name')->implode(', ')) }}" required>
                    @error('artists')<span class="field__error">{{ $message }}</span>@enderror</label>
                <div class="form__row">
                    <label class="field"><span class="field__label">Album</span>
                        <input type="text" name="album" value="{{ old('album', $track->album?->title) }}"></label>
                    <label class="field"><span class="field__label">Album artist</span>
                        <input type="text" name="album_artist" value="{{ old('album_artist', $track->album?->artist?->name) }}"></label>
                </div>
                <label class="field"><span class="field__label">Genres <em>(comma separated)</em></span>
                    <input type="text" name="genres" value="{{ old('genres', $track->genres->pluck('name')->implode(', ')) }}" placeholder="e.g. Alternative, Emo rap"></label>
                <div class="form__row form__row--3">
                    <label class="field @error('year') has-error @enderror"><span class="field__label">Year</span><input type="number" name="year" value="{{ old('year', $track->year) }}" min="1800" max="2100">@error('year')<span class="field__error">{{ $message }}</span>@enderror</label>
                    <label class="field"><span class="field__label">Track #</span><input type="number" name="track_number" value="{{ old('track_number', $track->track_number) }}" min="1" max="999"></label>
                    <label class="field"><span class="field__label">Disc #</span><input type="number" name="disc_number" value="{{ old('disc_number', $track->disc_number) }}" min="1" max="99"></label>
                </div>
                <label class="switch"><input type="checkbox" name="is_hidden" value="1" @checked($track->is_hidden)><span class="switch__ui"></span><span>Hidden from listeners</span></label>
                <label class="switch"><input type="checkbox" name="needs_review" value="1" @checked($track->needs_review)><span class="switch__ui"></span><span>Flag for review</span></label>
                <input type="hidden" name="metadata_lock_present" value="1">
                <label class="switch"><input type="checkbox" name="metadata_locked" value="1" @checked(old('metadata_lock_present') ? old('metadata_locked') : true)><span class="switch__ui"></span><span>Lock metadata <em class="muted">— a scan with “re-read tags” won't overwrite these edits{{ $track->metadata_locked ? '' : ' (currently unlocked)' }}</em></span></label>
            </div>
        </section>

        <section class="panel">
            <h2 class="panel__title">Lyrics</h2>
            <p class="muted">Paste plain lyrics or synchronized LRC (<code>[01:23.45] line</code>). Only add lyrics you are authorised to use.</p>
            <label class="field">
                <span class="field__label">Lyrics @if($track->lyric)<span class="tag">{{ $track->lyric->type === 'lrc' ? 'synchronized' : 'plain' }} · {{ $track->lyric->source }}</span>@endif</span>
                <textarea name="lyrics" rows="12" class="mono">{{ old('lyrics', $track->lyric?->content) }}</textarea>
            </label>
            <div class="form__row">
                <label class="field"><span class="field__label">…or import an .lrc / .txt file</span><input type="file" name="lyrics_file" accept=".lrc,.txt,text/plain"></label>
                @if ($track->lyric)
                    <label class="check check--end"><input type="checkbox" name="remove_lyrics" value="1"><span class="check__box">@icon('check')</span><span>Remove lyrics (when the box is empty)</span></label>
                @endif
            </div>
            @error('lyrics_file')<span class="field__error">{{ $message }}</span>@enderror
        </section>

        <div class="form__actions form__actions--sticky">
            <button type="submit" class="btn btn--primary">Save changes</button>
        </div>
    </div>
</form>

<section class="panel panel--danger">
    <h2 class="panel__title">Remove from catalog</h2>
    <p class="muted">Deletes the database entry, likes and playlist placements. @if($track->isYoutube()) It can be found again through YouTube search. @else <strong>The audio file is never deleted</strong> — a later scan would import it again. @endif</p>
    <form method="POST" action="{{ route('admin.tracks.destroy', $track) }}" data-confirm="Remove “{{ $track->title }}” from the catalog?">
        @csrf @method('DELETE')
        <button class="btn btn--danger" type="submit">@icon('trash') Remove track</button>
    </form>
</section>
@endsection
