@extends('layouts.app')
@section('title', $artist->name)
@section('page_class', 'page--artist')

@section('content')
@php($img = $artist->imageUrl())
<header class="artist-head">
    <div class="artist-head__bg" aria-hidden="true">@if ($img)<img src="{{ $img }}" alt="">@endif</div>
    <div class="artist-head__inner">
        @include('partials.cover', ['src' => $img, 'label' => $artist->name, 'seed' => 'ar'.$artist->id, 'round' => true, 'class' => 'artist-head__avatar'])
        <div>
            <span class="tag">Artist</span>
            <h1 class="display display--artist">{{ $artist->name }}</h1>
            <p class="collection-head__meta">
                {{ Html::plural($trackCount, 'track') }}
                · <span data-follower-count>{{ Html::plural($followers, 'follower') }}</span>
                @if ($listeners) · {{ Html::plural($listeners, 'listener') }} on this server @endif
            </p>
        </div>
    </div>
</header>

<div class="action-bar">
    <button class="play-btn play-btn--xl" data-play="artist:{{ $artist->id }}" aria-label="Play {{ $artist->name }}">
        <span class="play-btn__icon play-btn__icon--play">@icon('play')</span>
    </button>
    <button class="icon-btn icon-btn--lg" data-play="artist:{{ $artist->id }}" data-shuffle aria-label="Shuffle {{ $artist->name }}" title="Shuffle">@icon('shuffle')</button>
    <button class="btn btn--outline" data-follow="{{ $artist->id }}" aria-pressed="{{ $following ? 'true' : 'false' }}">
        <span class="when-off">Follow</span><span class="when-on">Following</span>
    </button>
    @if (auth()->user()->isAdmin())
        <a class="btn btn--ghost btn--sm" href="{{ route('admin.artists', ['q' => $artist->name]) }}">@icon('pencil') Edit</a>
    @endif
</div>

<section class="section">
    @include('partials.section-head', ['title' => 'Popular'])
    @include('partials.track-list', ['tracks' => $popular, 'context' => $artist->name, 'compact' => true, 'meta' => fn ($t) => $t->play_count ? Html::plural($t->play_count, 'play') : ''])
</section>

@if ($albums->isNotEmpty())
<section class="section">
    @include('partials.section-head', ['title' => 'Albums'])
    <div class="shelf">@foreach ($albums as $album) @include('partials.card-album', ['album' => $album, 'sub' => ($album->year ?: 'Album').' · '.Html::plural($album->tracks_count, 'track')]) @endforeach</div>
</section>
@endif

@if ($singles->isNotEmpty())
<section class="section">
    @include('partials.section-head', ['title' => 'Singles & EPs'])
    <div class="shelf">@foreach ($singles as $album) @include('partials.card-album', ['album' => $album, 'sub' => ($album->year ?: 'Single')]) @endforeach</div>
</section>
@endif

@if ($appearsOn->isNotEmpty())
<section class="section">
    @include('partials.section-head', ['title' => 'Appears on'])
    <div class="shelf">@foreach ($appearsOn as $album) @include('partials.card-album', ['album' => $album]) @endforeach</div>
</section>
@endif

@if ($related->isNotEmpty())
<section class="section">
    @include('partials.section-head', ['title' => 'Related artists', 'sub' => 'Shares genres or collaborations in this library.'])
    <div class="shelf">@foreach ($related as $r) @include('partials.card-artist', ['artist' => $r]) @endforeach</div>
</section>
@endif
@endsection
