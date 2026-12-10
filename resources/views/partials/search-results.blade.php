@php($r = $results)
@php($nothing = ! $r['top'] && $r['playlists']->isEmpty() && $r['genres']->isEmpty())
@if ($nothing)
    @include('partials.empty', [
        'icon' => 'search',
        'title' => 'No results for "'.$q.'"',
        'text' => 'Check the spelling, try fewer words, or search for an artist or album instead.',
    ])
@else
<div class="results">
    @if ($r['top'])
        <div class="results__top">
            <section class="top-result">
                <h2 class="section-head__title">Top result</h2>
                @php($top = $r['top'])
                @if ($top['type'] === 'artist')
                    <a class="top-result__card" href="{{ route('artists.show', $top['item']) }}" data-record-search>
                        @include('partials.cover', ['src' => $top['item']->imageUrl(), 'label' => $top['item']->name, 'seed' => 'ar'.$top['item']->id, 'round' => true, 'class' => 'top-result__art'])
                        <strong class="top-result__title">{{ $top['item']->name }}</strong>
                        <span class="tag">Artist</span>
                    </a>
                    <button class="card__play card__play--static" data-play="artist:{{ $top['item']->id }}" aria-label="Play">@icon('play')</button>
                @elseif ($top['type'] === 'album')
                    <a class="top-result__card" href="{{ route('albums.show', $top['item']) }}" data-record-search>
                        @include('partials.cover', ['src' => $top['item']->coverUrl(), 'label' => $top['item']->title, 'seed' => 'al'.$top['item']->id, 'class' => 'top-result__art'])
                        <strong class="top-result__title">{{ $top['item']->title }}</strong>
                        <span class="tag">Album · {{ $top['item']->artist?->name }}</span>
                    </a>
                    <button class="card__play card__play--static" data-play="album:{{ $top['item']->id }}" aria-label="Play">@icon('play')</button>
                @else
                    @php($t = $top['item'])
                    <div class="top-result__card" data-track="{{ Html::json($t->toPlayer(\App\Support\Boot::likedIds(auth()->user()))) }}">
                        @include('partials.cover', ['src' => $t->coverUrl(), 'label' => $t->title, 'seed' => 'al'.$t->album_id, 'class' => 'top-result__art'])
                        <strong class="top-result__title">{{ $t->title }}</strong>
                        <span class="tag">Song · {{ $t->artistNames() }}</span>
                        <button class="card__play card__play--static" data-action="play-card-track" data-record-search aria-label="Play {{ $t->title }}">@icon('play')</button>
                    </div>
                @endif
            </section>

            @if ($r['tracks']->count())
                <section class="results__songs">
                    <h2 class="section-head__title">Songs</h2>
                    @include('partials.track-list', ['tracks' => $r['tracks']->take(5), 'context' => 'Search: '.$q, 'compact' => true, 'showAlbum' => false])
                </section>
            @endif
        </div>
    @endif

    @if ($r['tracks']->count() > 5)
        <section class="section">
            @include('partials.section-head', ['title' => 'All songs', 'sub' => Html::plural($r['tracks']->total(), 'result')])
            @include('partials.track-list', ['tracks' => $r['tracks'], 'context' => 'Search: '.$q, 'offset' => ($r['tracks']->currentPage() - 1) * $r['tracks']->perPage()])
            @if ($r['tracks']->hasPages())
                <nav class="pager">
                    @if ($r['tracks']->previousPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $r['tracks']->previousPageUrl() }}">← Previous</a>@endif
                    <span class="muted">Page {{ $r['tracks']->currentPage() }} of {{ $r['tracks']->lastPage() }}</span>
                    @if ($r['tracks']->nextPageUrl())<a class="btn btn--ghost btn--sm" href="{{ $r['tracks']->nextPageUrl() }}">Next →</a>@endif
                </nav>
            @endif
        </section>
    @endif

    @if ($r['artists']->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['title' => 'Artists'])
            <div class="shelf">@foreach ($r['artists'] as $artist) @include('partials.card-artist', ['artist' => $artist]) @endforeach</div>
        </section>
    @endif

    @if ($r['albums']->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['title' => 'Albums'])
            <div class="shelf">@foreach ($r['albums'] as $album) @include('partials.card-album', ['album' => $album]) @endforeach</div>
        </section>
    @endif

    @if ($r['playlists']->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['title' => 'Playlists'])
            <div class="shelf">@foreach ($r['playlists'] as $playlist) @include('partials.card-playlist', ['playlist' => $playlist]) @endforeach</div>
        </section>
    @endif

    @if ($r['genres']->isNotEmpty())
        <section class="section">
            @include('partials.section-head', ['title' => 'Genres'])
            <div class="chips">
                @foreach ($r['genres'] as $g)<a class="chip" href="{{ route('genres.show', $g) }}">@icon('tag', 'ico--xs'){{ $g->name }}</a>@endforeach
            </div>
        </section>
    @endif
</div>
@endif
