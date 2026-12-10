@extends('layouts.app')
@section('title', 'Home')
@section('nav', 'home')
@section('page_class', 'page--home has-bg')

@section('content')
<section class="hero">
    <div class="hero__inner">
        <p class="eyebrow" data-greeting data-name="{{ auth()->user()->name }}">Hello, {{ auth()->user()->name }}</p>
        @if ($hero)
            <div class="hero__feature">
                <a href="{{ route('albums.show', $hero) }}" class="hero__art" style="--accent-local: {{ $hero->accent_color ?? 'var(--accent)' }}">
                    @include('partials.cover', ['src' => $hero->coverUrl(), 'label' => $hero->title, 'seed' => 'al'.$hero->id])
                </a>
                <div class="hero__copy">
                    <span class="tag">{{ \App\Models\SiteSetting::get('featured_album_id') ? 'Featured' : 'Latest in the library' }}</span>
                    <h1 class="display display--hero"><a href="{{ route('albums.show', $hero) }}">{{ $hero->title }}</a></h1>
                    <p class="hero__meta">
                        @if ($hero->artist)<a href="{{ route('artists.show', $hero->artist) }}">{{ $hero->artist->name }}</a> · @endif
                        {{ Html::plural($heroTracks->count(), 'track') }} · {{ Html::longDuration($heroTracks->sum('duration')) }}
                        @if ($hero->year) · {{ $hero->year }} @endif
                    </p>
                    @if ($heroTagline)<p class="hero__tagline">{{ $heroTagline }}</p>@endif
                    <div class="hero__actions">
                        <button class="btn btn--primary btn--lg" data-play="album:{{ $hero->id }}">@icon('play') Play</button>
                        <button class="btn btn--glass btn--lg" data-play="album:{{ $hero->id }}" data-shuffle>@icon('shuffle') Shuffle</button>
                    </div>
                </div>
            </div>
        @else
            <h1 class="display display--hero">The Sound Universe</h1>
            <p class="hero__meta">Every Sound Leaves Something Behind.</p>
        @endif
    </div>
</section>

@if ($catalogEmpty)
    @include('partials.empty', [
        'icon' => 'music',
        'title' => 'The library is still silent',
        'text' => auth()->user()->isAdmin()
            ? 'Put your music files in the library folder and run a scan, or upload them from the admin dashboard.'
            : 'An administrator needs to import music before anything can play.',
        'action' => auth()->user()->isAdmin() ? ['url' => route('admin.import'), 'label' => 'Import music'] : null,
    ])
@else
<div class="sections">
    @if ($continueAlbums->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '01', 'title' => 'Continue listening'])
        <div class="quick-grid">
            @foreach ($continueAlbums as $album)
                <div class="quick">
                    <a href="{{ route('albums.show', $album) }}" class="quick__link">
                        @include('partials.cover', ['src' => $album->coverUrl(), 'label' => $album->title, 'seed' => 'al'.$album->id, 'class' => 'quick__cover'])
                        <span class="quick__title">{{ $album->title }}</span>
                    </a>
                    <button class="quick__play" data-play="album:{{ $album->id }}" aria-label="Play {{ $album->title }}">@icon('play')</button>
                </div>
            @endforeach
        </div>
    </section>
    @endif

    @if ($recentlyPlayed->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '02', 'title' => 'Recently played', 'link' => route('recent')])
        <div class="shelf">
            @foreach ($recentlyPlayed as $t)
                <article class="card card--track" data-track="{{ Html::json($t->toPlayer(\App\Support\Boot::likedIds(auth()->user()))) }}">
                    <button class="card__link card__link--btn" data-action="play-card-track" aria-label="Play {{ $t->title }}">
                        <div class="card__art">@include('partials.cover', ['src' => $t->coverUrl(), 'label' => $t->title, 'seed' => 'al'.$t->album_id])</div>
                        <h3 class="card__title">{{ $t->title }}</h3>
                        <p class="card__sub">{{ $t->artistNames() }}</p>
                    </button>
                    <span class="card__play" aria-hidden="true">@icon('play')</span>
                </article>
            @endforeach
        </div>
    </section>
    @endif

    @if ($recommended->isNotEmpty())
    <section class="section">
        @include('partials.section-head', [
            'idx' => '03',
            'title' => 'Recommended for you',
            'sub' => $hasHistory ? 'Picked from the artists and genres you actually play.' : 'A starting point from the catalog — this adapts as you listen.',
        ])
        @include('partials.track-list', ['tracks' => $recommended, 'context' => 'Recommended for you', 'compact' => true, 'class' => 'tracks--two-col'])
    </section>
    @endif

    @if ($discover->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '04', 'title' => 'Discover something new', 'sub' => 'Tracks you have never played.', 'link' => route('discover'), 'linkLabel' => 'Discover'])
        <div class="shelf">
            @foreach ($discover as $t)
                <article class="card card--track" data-track="{{ Html::json($t->toPlayer(\App\Support\Boot::likedIds(auth()->user()))) }}">
                    <button class="card__link card__link--btn" data-action="play-card-track" aria-label="Play {{ $t->title }}">
                        <div class="card__art">@include('partials.cover', ['src' => $t->coverUrl(), 'label' => $t->title, 'seed' => 'al'.$t->album_id])</div>
                        <h3 class="card__title">{{ $t->title }}</h3>
                        <p class="card__sub">{{ $t->artistNames() }}</p>
                    </button>
                    <span class="card__play" aria-hidden="true">@icon('play')</span>
                </article>
            @endforeach
        </div>
    </section>
    @endif

    <section class="section">
        @include('partials.section-head', ['idx' => '05', 'title' => 'Recently added albums'])
        <div class="shelf">
            @foreach ($recentAlbums as $album)
                @include('partials.card-album', ['album' => $album])
            @endforeach
        </div>
    </section>

    @if ($popular->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '06', 'title' => 'Popular on AFTERTONE', 'sub' => 'Most played by listeners on this server.'])
        @include('partials.track-list', ['tracks' => $popular, 'context' => 'Popular tracks', 'compact' => true, 'class' => 'tracks--two-col', 'meta' => fn ($t) => Html::plural($t->play_count, 'play')])
    </section>
    @endif

    @if ($artists->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '07', 'title' => 'Featured artists'])
        <div class="shelf">
            @foreach ($artists as $artist)
                @include('partials.card-artist', ['artist' => $artist])
            @endforeach
        </div>
    </section>
    @endif

    <section class="section">
        @include('partials.section-head', ['idx' => '08', 'title' => 'Your playlists', 'link' => route('playlists.index')])
        @if ($playlists->isEmpty())
            <div class="inline-empty">
                <p>You haven't made a playlist yet.</p>
                <button class="btn btn--glass" data-action="new-playlist">@icon('plus') New playlist</button>
            </div>
        @else
            <div class="shelf">
                @foreach ($playlists as $playlist)
                    @include('partials.card-playlist', ['playlist' => $playlist])
                @endforeach
            </div>
        @endif
    </section>

    @if ($genres->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['idx' => '09', 'title' => 'Browse by genre'])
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
</div>
@endif
@endsection
