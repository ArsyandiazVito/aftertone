@extends('layouts.app')
@section('title', $album->title)
@section('page_class', 'page--album')

@section('content')
<header class="collection-head" style="--accent-local: {{ $album->accent_color ?? 'var(--accent)' }}">
    <div class="collection-head__glow"></div>
    @include('partials.cover', ['src' => $album->coverUrl(), 'label' => $album->title, 'seed' => 'al'.$album->id, 'class' => 'collection-head__art'])
    <div class="collection-head__copy">
        <span class="tag">{{ $album->is_single || $tracks->count() === 1 ? 'Single' : ($tracks->count() <= 6 ? 'EP' : 'Album') }}</span>
        <h1 class="display">{{ $album->title }}</h1>
        <p class="collection-head__meta">
            @if ($album->artist)<a href="{{ route('artists.show', $album->artist) }}" class="strong-link">{{ $album->artist->name }}</a>@else Various Artists @endif
            @if ($album->year) · {{ $album->year }} @endif
            · {{ Html::plural($tracks->count(), 'track') }} · {{ Html::longDuration($duration) }}
        </p>
        @if ($genres->isNotEmpty())
            <div class="chips chips--sm">@foreach ($genres as $g)<a class="chip" href="{{ route('genres.show', $g) }}">{{ $g->name }}</a>@endforeach</div>
        @endif
    </div>
</header>

<div class="action-bar">
    <button class="play-btn play-btn--xl" data-play="album:{{ $album->id }}" aria-label="Play {{ $album->title }}">
        <span class="play-btn__icon play-btn__icon--play">@icon('play')</span>
    </button>
    <button class="icon-btn icon-btn--lg" data-play="album:{{ $album->id }}" data-shuffle aria-label="Shuffle album" title="Shuffle">@icon('shuffle')</button>
    <button class="icon-btn icon-btn--lg like-btn" data-save-album="{{ $album->id }}" aria-pressed="{{ $saved ? 'true' : 'false' }}" aria-label="{{ $saved ? 'Remove from your library' : 'Save to your library' }}" title="Save album">@icon('heart', 'ico-off')@icon('heart-fill', 'ico-on')</button>
    <button class="icon-btn icon-btn--lg" data-action="collection-menu" data-collection="album:{{ $album->id }}" aria-label="More options">@icon('more')</button>
    @if (auth()->user()->isAdmin())
        <a class="btn btn--ghost btn--sm" href="{{ route('admin.albums', ['q' => $album->title]) }}">@icon('pencil') Edit</a>
    @endif
</div>

@include('partials.track-list', ['tracks' => $tracks, 'context' => $album->title, 'showAlbum' => false, 'showCover' => false, 'useTrackNumbers' => true])

<p class="fineprint">
    @if ($album->year)Released {{ $album->year }}. @endif
    Metadata comes from the audio files in this library.
</p>

@if ($more->isNotEmpty())
<section class="section">
    @include('partials.section-head', ['title' => 'More by '.$album->artist->name, 'link' => route('artists.show', $album->artist), 'linkLabel' => 'Artist'])
    <div class="shelf">@foreach ($more as $a) @include('partials.card-album', ['album' => $a]) @endforeach</div>
</section>
@endif
@endsection
