@extends('layouts.app')
@section('title', 'Discover')
@section('nav', 'discover')
@section('page_class', 'page--discover')

@section('content')
<header class="page-head">
    <p class="eyebrow">Discover</p>
    <h1 class="display">Find your next<br><em>favourite sound.</em></h1>
    <p class="page-head__sub">
        {{ $personal ? 'Suggestions are weighted by the artists and genres you like, follow and play.' : 'Start listening and liking songs — suggestions will follow your taste. No AI involved, just your own history.' }}
    </p>
    <div class="page-head__actions">
        <button class="btn btn--primary" data-play="all:random" data-shuffle>@icon('shuffle') Shuffle the whole library</button>
    </div>
</header>

<div class="sections">
    @if ($genres->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['idx' => 'A', 'title' => 'Genres'])
            <div class="genre-grid">
                @foreach ($genres as $genre)
                    <a href="{{ route('genres.show', $genre) }}" class="genre-tile" style="--h: {{ $genre->hue() }}">
                        <span class="genre-tile__name">{{ $genre->name }}</span>
                        <span class="genre-tile__count">{{ Html::plural($genre->tracks_count, 'track') }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($albums->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['idx' => 'B', 'title' => 'Albums to try', 'sub' => 'Not in your saved albums yet.'])
            <div class="shelf">@foreach ($albums as $album) @include('partials.card-album', ['album' => $album]) @endforeach</div>
        </section>
    @endif

    @if ($artists->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['idx' => 'C', 'title' => 'Artists to follow'])
            <div class="shelf">@foreach ($artists as $artist) @include('partials.card-artist', ['artist' => $artist]) @endforeach</div>
        </section>
    @endif

    <div class="split">
        <section class="section">
            @include('partials.section-head', ['idx' => 'D', 'title' => 'Recently added'])
            @include('partials.track-list', ['tracks' => $recent, 'context' => 'Recently added', 'compact' => true, 'showAlbum' => false])
        </section>
        <section class="section">
            @include('partials.section-head', ['idx' => 'E', 'title' => 'Random discovery', 'sub' => 'A fresh shuffle every visit.'])
            @include('partials.track-list', ['tracks' => $random, 'context' => 'Random discovery', 'compact' => true, 'showAlbum' => false])
        </section>
    </div>

    @if ($popular->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['idx' => 'F', 'title' => 'Popular right now'])
            @include('partials.track-list', ['tracks' => $popular, 'context' => 'Popular tracks', 'meta' => fn ($t) => Html::plural($t->play_count, 'play')])
        </section>
    @endif
</div>
@endsection
