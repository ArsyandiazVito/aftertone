@extends('layouts.app')
@section('title', 'Liked Songs')
@section('nav', 'liked')
@section('page_class', 'page--liked')

@section('content')
<header class="collection-head collection-head--liked">
    <div class="collection-head__glow"></div>
    <div class="collection-head__art liked-art">@icon('heart-fill')</div>
    <div class="collection-head__copy">
        <span class="tag">Playlist</span>
        <h1 class="display">Liked Songs</h1>
        <p class="collection-head__meta">{{ auth()->user()->name }} · {{ Html::plural($tracks->count(), 'song') }} · {{ Html::longDuration($tracks->sum('duration')) }}</p>
    </div>
</header>

@if ($tracks->isEmpty())
    @include('partials.empty', ['icon' => 'heart', 'title' => 'Songs you like will appear here', 'text' => 'Tap the heart next to any song — in a list or in the player.', 'action' => ['url' => route('discover'), 'label' => 'Find something to love']])
@else
    <div class="action-bar">
        <button class="play-btn play-btn--xl" data-play="liked:me" aria-label="Play Liked Songs"><span class="play-btn__icon play-btn__icon--play">@icon('play')</span></button>
        <button class="icon-btn icon-btn--lg" data-play="liked:me" data-shuffle aria-label="Shuffle Liked Songs">@icon('shuffle')</button>
        <label class="select-inline select-inline--right">
            <span class="sr-only">Sort</span>
            <select data-pref="library_sort" aria-label="Sort liked songs">
                @foreach (['recent' => 'Recently added', 'alpha' => 'Title', 'artist' => 'Artist', 'album' => 'Album', 'played' => 'Most played'] as $k => $label)
                    <option value="{{ $k }}" @selected($sort === $k)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    @include('partials.track-list', ['tracks' => $tracks, 'context' => 'Liked Songs', 'class' => 'tracks--liked'])
@endif
@endsection
