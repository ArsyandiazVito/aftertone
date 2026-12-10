@extends('layouts.app')
@section('title', 'Your Library')
@section('nav', 'library')
@section('page_class', 'page--library')

@section('content')
<header class="page-head page-head--row">
    <div>
        <p class="eyebrow">Your collection</p>
        <h1 class="display">Library</h1>
    </div>
    <div class="toolbar">
        <label class="select-inline">
            <span class="sr-only">Sort by</span>
            <select data-pref="library_sort" aria-label="Sort library">
                @foreach (['recent' => 'Recently added', 'played' => 'Recently played', 'alpha' => 'Alphabetical', 'artist' => 'Artist', 'album' => 'Album'] as $k => $label)
                    <option value="{{ $k }}" @selected($sort === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <div class="segmented" role="group" aria-label="View">
            <button class="segmented__btn" data-pref-set="library_view:grid" aria-pressed="{{ $view === 'grid' ? 'true' : 'false' }}" aria-label="Grid view">@icon('grid')</button>
            <button class="segmented__btn" data-pref-set="library_view:list" aria-pressed="{{ $view === 'list' ? 'true' : 'false' }}" aria-label="List view">@icon('queue')</button>
        </div>
        <button class="btn btn--primary" data-action="new-playlist">@icon('plus') New playlist</button>
    </div>
</header>

<nav class="pills" aria-label="Library sections">
    <a href="{{ route('library', ['tab' => 'playlists']) }}" class="pill" @if($tab === 'playlists') aria-current="page" @endif>Playlists <span>{{ $playlists->count() }}</span></a>
    <a href="{{ route('library', ['tab' => 'albums']) }}" class="pill" @if($tab === 'albums') aria-current="page" @endif>Albums <span>{{ $albums->count() }}</span></a>
    <a href="{{ route('library', ['tab' => 'artists']) }}" class="pill" @if($tab === 'artists') aria-current="page" @endif>Artists <span>{{ $artists->count() }}</span></a>
    <a href="{{ route('liked') }}" class="pill">Liked Songs <span>{{ $likedCount }}</span></a>
    <a href="{{ route('recent') }}" class="pill">History</a>
</nav>

<div class="collection collection--{{ $view }}">
    @if ($tab === 'playlists')
        <a href="{{ route('liked') }}" class="liked-tile">
            <div class="liked-tile__art">@icon('heart-fill')</div>
            <div class="liked-tile__text"><strong>Liked Songs</strong><span>{{ Html::plural($likedCount, 'song') }}</span></div>
        </a>
        @forelse ($playlists as $playlist)
            @if ($view === 'grid')
                @include('partials.card-playlist', ['playlist' => $playlist])
            @else
                <div class="row-item">
                    <a href="{{ route('playlists.show', $playlist) }}" class="row-item__link">
                        @include('partials.cover', ['src' => $playlist->coverUrl(), 'mosaic' => $playlist->mosaic(), 'label' => $playlist->name, 'seed' => 'pl'.$playlist->id, 'class' => 'row-item__art'])
                        <span class="row-item__text"><strong>{{ $playlist->name }}</strong><span>{{ $playlist->is_public ? 'Public' : 'Private' }} · {{ Html::plural($playlist->tracks_count, 'song') }}</span></span>
                    </a>
                    <button class="icon-btn" data-play="playlist:{{ $playlist->id }}" aria-label="Play {{ $playlist->name }}">@icon('play')</button>
                </div>
            @endif
        @empty
            @include('partials.empty', ['icon' => 'list-music', 'title' => 'Create your first playlist', 'text' => 'Use the + button, or add any song to a new playlist from its ••• menu.', 'class' => 'empty--span'])
        @endforelse
    @elseif ($tab === 'albums')
        @forelse ($albums as $album)
            @if ($view === 'grid')
                @include('partials.card-album', ['album' => $album])
            @else
                <div class="row-item">
                    <a href="{{ route('albums.show', $album) }}" class="row-item__link">
                        @include('partials.cover', ['src' => $album->coverUrl(), 'label' => $album->title, 'seed' => 'al'.$album->id, 'class' => 'row-item__art'])
                        <span class="row-item__text"><strong>{{ $album->title }}</strong><span>{{ $album->artist?->name }}@if($album->year) · {{ $album->year }}@endif</span></span>
                    </a>
                    <button class="icon-btn" data-play="album:{{ $album->id }}" aria-label="Play {{ $album->title }}">@icon('play')</button>
                </div>
            @endif
        @empty
            @include('partials.empty', ['icon' => 'disc', 'title' => 'No saved albums yet', 'text' => 'Tap the heart on any album page to keep it here.', 'action' => ['url' => route('discover'), 'label' => 'Discover albums'], 'class' => 'empty--span'])
        @endforelse
    @else
        @forelse ($artists as $artist)
            @if ($view === 'grid')
                @include('partials.card-artist', ['artist' => $artist])
            @else
                <div class="row-item">
                    <a href="{{ route('artists.show', $artist) }}" class="row-item__link">
                        @include('partials.cover', ['src' => $artist->imageUrl(), 'label' => $artist->name, 'seed' => 'ar'.$artist->id, 'round' => true, 'class' => 'row-item__art'])
                        <span class="row-item__text"><strong>{{ $artist->name }}</strong><span>Artist</span></span>
                    </a>
                    <button class="icon-btn" data-play="artist:{{ $artist->id }}" aria-label="Play {{ $artist->name }}">@icon('play')</button>
                </div>
            @endif
        @empty
            @include('partials.empty', ['icon' => 'user', 'title' => 'Not following anyone yet', 'text' => 'Follow artists from their page to see them here.', 'class' => 'empty--span'])
        @endforelse
    @endif
</div>
@endsection
