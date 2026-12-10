<article class="card">
    <a href="{{ route('playlists.show', $playlist) }}" class="card__link">
        <div class="card__art">
            @include('partials.cover', ['src' => $playlist->coverUrl(), 'mosaic' => $playlist->mosaic(), 'label' => $playlist->name, 'seed' => 'pl'.$playlist->id])
        </div>
        <h3 class="card__title" title="{{ $playlist->name }}">{{ $playlist->name }}</h3>
        <p class="card__sub">
            @if ((int) $playlist->user_id === (int) auth()->id())
                {{ $playlist->is_public ? 'Public' : 'Private' }} · {{ isset($playlist->tracks_count) ? Html::plural($playlist->tracks_count, 'song') : 'Playlist' }}
            @else
                By {{ $playlist->user?->name ?? 'a listener' }}
            @endif
        </p>
    </a>
    <button class="card__play" data-play="playlist:{{ $playlist->id }}" aria-label="Play {{ $playlist->name }}">@icon('play')</button>
</article>
