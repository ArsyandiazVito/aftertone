<article class="card">
    <a href="{{ route('albums.show', $album) }}" class="card__link">
        <div class="card__art">
            @include('partials.cover', ['src' => $album->coverUrl(), 'label' => $album->title, 'seed' => 'al'.$album->id])
        </div>
        <h3 class="card__title" title="{{ $album->title }}">{{ $album->title }}</h3>
        <p class="card__sub">{{ $sub ?? (($album->artist?->name ?? 'Various Artists').($album->year ? ' · '.$album->year : '')) }}</p>
    </a>
    <button class="card__play" data-play="album:{{ $album->id }}" aria-label="Play {{ $album->title }}">@icon('play')</button>
</article>
