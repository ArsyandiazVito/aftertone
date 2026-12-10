@extends('layouts.app')
@section('title', $q !== '' ? 'Search: '.$q : 'Search')
@section('nav', 'search')
@section('page_class', 'page--search has-bg')

@section('content')
<section class="search-hero">
    <p class="eyebrow">Into the Frequencies</p>
    <form class="searchbox" action="{{ route('search') }}" method="GET" role="search" data-search-form autocomplete="off">
        @icon('search', 'searchbox__icon')
        <input type="hidden" name="tab" value="{{ $tab }}" data-search-tab-input>
        <input type="search" name="q" value="{{ $q }}" placeholder="{{ $tab === 'youtube' ? 'Search YouTube or paste a YouTube link' : 'Songs, artists, albums, playlists, genres' }}" aria-label="Search the library" data-search-input maxlength="120" autocomplete="off" spellcheck="false" @if($q === '') autofocus @endif>
        <button type="button" class="icon-btn searchbox__clear" data-search-clear aria-label="Clear search" @if($q === '') hidden @endif>@icon('x')</button>
        <ul class="suggest" data-suggest role="listbox" hidden></ul>
    </form>
    @if ($youtube['enabled'])
        <nav class="pills pills--search" role="tablist" aria-label="Search source">
            <button type="button" class="pill" role="tab" data-search-tab="library" @if($tab === 'library') aria-current="page" @endif>@icon('library', 'ico--xs') In your library</button>
            <button type="button" class="pill" role="tab" data-search-tab="youtube" @if($tab === 'youtube') aria-current="page" @endif>@icon('video', 'ico--xs') YouTube</button>
        </nav>
    @endif
</section>

<div class="search-body">
    <div data-search-idle @if($q !== '') hidden @endif>
        @if ($history->isNotEmpty())
            <section class="section section--tight">
                <header class="section-head">
                    <div class="section-head__text"><h2 class="section-head__title">Recent searches</h2></div>
                    <button class="section-head__more link-btn" data-action="clear-search-history">Clear history</button>
                </header>
                <div class="chips" data-history>
                    @foreach ($history as $h)
                        <a class="chip" href="{{ route('search', ['q' => $h]) }}" data-search-term="{{ $h }}">@icon('clock', 'ico--xs'){{ $h }}</a>
                    @endforeach
                </div>
            </section>
        @endif

        <section class="section">
            @include('partials.section-head', ['title' => 'Browse all'])
            @if ($genres->isEmpty())
                <p class="muted">No genres yet — genres come from your music's metadata or can be added in the admin dashboard.</p>
            @else
                <div class="genre-grid genre-grid--lg">
                    @foreach ($genres as $genre)
                        <a href="{{ route('genres.show', $genre) }}" class="genre-tile" style="--h: {{ $genre->hue() }}">
                            <span class="genre-tile__name">{{ $genre->name }}</span>
                            <span class="genre-tile__count">{{ Html::plural($genre->tracks_count, 'track') }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <div class="search-results" data-search-results aria-live="polite" @if($tab === 'youtube') hidden @endif>
        @if ($results)
            @include('partials.search-results', ['q' => $q, 'results' => $results])
        @endif
    </div>
    @if ($youtube['enabled'])
        <div class="search-results" data-yt-results aria-live="polite" data-can-search="{{ $youtube['search'] ? '1' : '0' }}" @if($tab !== 'youtube') hidden @endif>
            @include('partials.youtube-intro', ['canSearch' => $youtube['search']])
        </div>
    @endif
</div>
@endsection
