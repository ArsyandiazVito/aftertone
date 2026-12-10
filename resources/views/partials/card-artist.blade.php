<article class="card card--artist">
    <a href="{{ route('artists.show', $artist) }}" class="card__link">
        <div class="card__art">
            @include('partials.cover', ['src' => $artist->imageUrl(), 'label' => $artist->name, 'seed' => 'ar'.$artist->id, 'round' => true])
        </div>
        <h3 class="card__title" title="{{ $artist->name }}">{{ $artist->name }}</h3>
        <p class="card__sub">{{ $sub ?? 'Artist' }}</p>
    </a>
    <button class="card__play" data-play="artist:{{ $artist->id }}" aria-label="Play {{ $artist->name }}">@icon('play')</button>
</article>
