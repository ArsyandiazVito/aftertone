@extends('layouts.app')
@section('title', $genre->name)
@section('nav', 'discover')
@section('page_class', 'page--genre')

@section('content')
<header class="collection-head" style="--h: {{ $genre->hue() }}">
    <div class="collection-head__glow"></div>
    <div class="collection-head__art genre-tile genre-tile--art" style="--h: {{ $genre->hue() }}"><span class="genre-tile__name">{{ $genre->name }}</span></div>
    <div class="collection-head__copy">
        <span class="tag">Genre</span>
        <h1 class="display">{{ $genre->name }}</h1>
        <p class="collection-head__meta">{{ Html::plural($tracks->total(), 'track') }}</p>
        <div class="collection-head__actions">
            <button class="btn btn--primary btn--lg" data-play="genre:{{ $genre->slug }}">@icon('play') Play</button>
            <button class="btn btn--glass btn--lg" data-play="genre:{{ $genre->slug }}" data-shuffle>@icon('shuffle') Shuffle</button>
        </div>
    </div>
</header>

@if ($albums->isNotEmpty())
    <section class="section">
        @include('partials.section-head', ['title' => 'Albums'])
        <div class="shelf">@foreach ($albums as $album) @include('partials.card-album', ['album' => $album]) @endforeach</div>
    </section>
@endif

<section class="section">
    @include('partials.section-head', ['title' => 'Tracks'])
    @include('partials.track-list', ['tracks' => $tracks, 'context' => $genre->name, 'offset' => ($tracks->currentPage() - 1) * $tracks->perPage()])
    @if ($tracks->hasPages())
        <nav class="pager">
            @if ($tracks->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $tracks->previousPageUrl() }}">← Previous</a>@endif
            <span class="muted">Page {{ $tracks->currentPage() }} of {{ $tracks->lastPage() }}</span>
            @if ($tracks->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $tracks->nextPageUrl() }}">Next →</a>@endif
        </nav>
    @endif
</section>
@endsection
