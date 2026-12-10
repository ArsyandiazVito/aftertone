@extends('layouts.app')
@section('title', $playlist->name)
@section('nav', 'playlists')
@section('page_class', 'page--playlist')

@section('content')
<header class="collection-head" style="--h: {{ $playlist->hue() }}">
    <div class="collection-head__glow collection-head__glow--hue"></div>
    @include('partials.cover', ['src' => $playlist->coverUrl(), 'mosaic' => $playlist->mosaic(), 'label' => $playlist->name, 'seed' => 'pl'.$playlist->id, 'class' => 'collection-head__art'])
    <div class="collection-head__copy">
        <span class="tag">@icon($playlist->is_public ? 'globe' : 'lock', 'ico--xs') {{ $playlist->is_public ? 'Public playlist' : 'Private playlist' }}</span>
        <h1 class="display">{{ $playlist->name }}</h1>
        @if ($playlist->description)<p class="collection-head__desc">{{ $playlist->description }}</p>@endif
        <p class="collection-head__meta">{{ $playlist->user->name }} · {{ Html::plural($tracks->count(), 'song') }}@if($tracks->count()) · {{ Html::longDuration($duration) }}@endif</p>
    </div>
</header>

<div class="action-bar">
    @if ($tracks->isNotEmpty())
        <button class="play-btn play-btn--xl" data-play="playlist:{{ $playlist->id }}" aria-label="Play {{ $playlist->name }}"><span class="play-btn__icon play-btn__icon--play">@icon('play')</span></button>
        <button class="icon-btn icon-btn--lg" data-play="playlist:{{ $playlist->id }}" data-shuffle aria-label="Shuffle playlist" title="Shuffle">@icon('shuffle')</button>
    @endif
    @if ($canEdit)
        <button class="btn btn--outline" data-dialog-open="dlg-edit-playlist">@icon('pencil') Edit details</button>
    @endif
    @if ($playlist->is_public)
        <button class="btn btn--ghost" data-copy="{{ route('playlists.show', $playlist) }}">@icon('link') Copy link</button>
    @endif
    <form method="POST" action="{{ route('playlists.duplicate', $playlist) }}">
        @csrf
        <button class="btn btn--ghost" type="submit">@icon('copy') Duplicate</button>
    </form>
</div>

@if ($tracks->isEmpty())
    @include('partials.empty', [
        'icon' => 'list-music',
        'title' => $canEdit ? 'Let\'s find something for this playlist' : 'This playlist is empty',
        'text' => $canEdit ? 'Open any song\'s ••• menu and choose "Add to playlist".' : null,
        'action' => $canEdit ? ['url' => route('search'), 'label' => 'Search songs'] : null,
    ])
@else
    @include('partials.track-list', [
        'tracks' => $tracks,
        'context' => $playlist->name,
        'sortable' => $canEdit ? 'playlist:'.$playlist->id : null,
        'removable' => $canEdit ? $playlist->id : null,
    ])
    @if ($canEdit)<p class="fineprint">Drag the handle on the right of a song to reorder. Changes save automatically.</p>@endif
@endif

@if ($canEdit)
<dialog class="dialog" id="dlg-edit-playlist">
    <form method="POST" action="{{ route('playlists.update', $playlist) }}" enctype="multipart/form-data" class="dialog__card dialog__card--wide">
        @csrf @method('PUT')
        <header class="dialog__head">
            <h2>Edit playlist</h2>
            <button class="icon-btn" type="button" data-dialog-close aria-label="Close">@icon('x')</button>
        </header>
        <div class="edit-grid">
            <label class="cover-picker">
                @include('partials.cover', ['src' => $playlist->coverUrl(), 'mosaic' => $playlist->mosaic(), 'label' => $playlist->name, 'seed' => 'pl'.$playlist->id])
                <span class="cover-picker__hint">@icon('image') Choose image</span>
                <input type="file" name="cover" accept="image/jpeg,image/png,image/webp" data-preview-input>
            </label>
            <div>
                <label class="field @error('name') has-error @enderror">
                    <span class="field__label">Name</span>
                    <input type="text" name="name" value="{{ old('name', $playlist->name) }}" maxlength="120" required>
                    @error('name')<span class="field__error">{{ $message }}</span>@enderror
                </label>
                <label class="field">
                    <span class="field__label">Description</span>
                    <textarea name="description" rows="3" maxlength="500">{{ old('description', $playlist->description) }}</textarea>
                </label>
                <label class="switch"><input type="checkbox" name="is_public" value="1" @checked($playlist->is_public)><span class="switch__ui"></span><span>Public — visible to every listener on this server</span></label>
                @if ($playlist->cover_path)
                    <label class="check"><input type="checkbox" name="remove_cover" value="1"><span class="check__box">@icon('check')</span><span>Use automatic cover instead</span></label>
                @endif
                @error('cover')<span class="field__error">{{ $message }}</span>@enderror
            </div>
        </div>
        <footer class="dialog__foot dialog__foot--split">
            <button type="button" class="btn btn--danger-ghost" data-dialog-open="dlg-delete-playlist">@icon('trash') Delete</button>
            <div>
                <button type="button" class="btn btn--ghost" data-dialog-close>Cancel</button>
                <button type="submit" class="btn btn--primary">Save</button>
            </div>
        </footer>
    </form>
</dialog>

<dialog class="dialog" id="dlg-delete-playlist">
    <form method="POST" action="{{ route('playlists.destroy', $playlist) }}" class="dialog__card">
        @csrf @method('DELETE')
        <header class="dialog__head"><h2>Delete “{{ $playlist->name }}”?</h2></header>
        <p class="muted">This removes the playlist for good. The songs stay in the library.</p>
        <footer class="dialog__foot">
            <button type="button" class="btn btn--ghost" data-dialog-close>Keep it</button>
            <button type="submit" class="btn btn--danger">Delete playlist</button>
        </footer>
    </form>
</dialog>
@if ($errors->any())<span hidden data-open-dialog="dlg-edit-playlist"></span>@endif
@endif
@endsection
