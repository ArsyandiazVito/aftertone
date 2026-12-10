@php
    $liked = \App\Support\Boot::likedIds(auth()->user());
    $showAlbum = $showAlbum ?? true;
    $showCover = $showCover ?? true;
    $useTrackNumbers = $useTrackNumbers ?? false;
    $sortable = $sortable ?? null;          // "playlist:ID" when the owner may reorder
    $removable = $removable ?? null;        // playlist id the rows can be removed from
    $meta = $meta ?? null;                  // optional closure: fn(Track) => string
    $offset = $offset ?? 0;
@endphp
<ol class="tracks {{ $class ?? '' }} {{ $showAlbum ? '' : 'tracks--no-album' }}"
    data-tracklist
    data-context="{{ $context ?? '' }}"
    @if ($sortable) data-sortable="{{ $sortable }}" @endif
    @if ($removable) data-removable="{{ $removable }}" @endif>
    @if (! ($compact ?? false))
        <li class="tracks__head" aria-hidden="true">
            <span>#</span><span>Title</span>@if ($showAlbum)<span>Album</span>@endif<span></span><span>@icon('clock', 'ico--xs')</span><span></span>
        </li>
    @endif
    @foreach ($tracks as $i => $track)
        @php($p = $track->toPlayer($liked))
        <li class="track" data-track="{{ Html::json($p) }}" data-id="{{ $track->id }}">
            <span class="track__num">
                <span class="track__idx">{{ $useTrackNumbers && $track->track_number ? $track->track_number : $offset + $i + 1 }}</span>
                <span class="track__eq" aria-hidden="true"><i></i><i></i><i></i></span>
                <button class="track__play" data-action="play-row" aria-label="Play {{ $track->title }}">@icon('play')</button>
            </span>
            <div class="track__main">
                @if ($showCover)
                    @include('partials.cover', ['src' => $p['cover'], 'label' => $track->title, 'seed' => 'al'.$track->album_id, 'class' => 'track__cover'])
                @endif
                <div class="track__text">
                    <span class="track__title">{{ $track->title }}@if ($track->format === 'flac' || $track->format === 'wav')<span class="badge badge--hq" title="Lossless {{ strtoupper($track->format) }}">HQ</span>@elseif ($track->source === 'youtube')<span class="badge badge--yt" title="Plays from YouTube">YT</span>@endif</span>
                    <span class="track__artists">
                        @foreach ($p['artists'] as $a)<a href="{{ $a['url'] }}">{{ $a['name'] }}</a>@if (! $loop->last), @endif @endforeach
                    </span>
                </div>
            </div>
            @if ($showAlbum)
                <span class="track__album">@if ($p['album'])<a href="{{ $p['album']['url'] }}">{{ $p['album']['title'] }}</a>@endif</span>
            @endif
            <span class="track__meta">@if ($meta){{ $meta($track) }}@endif</span>
            <button class="icon-btn icon-btn--sm like-btn" data-like="{{ $track->id }}" aria-pressed="{{ $p['liked'] ? 'true' : 'false' }}" aria-label="{{ $p['liked'] ? 'Remove from Liked Songs' : 'Save to Liked Songs' }}">@icon('heart', 'ico-off')@icon('heart-fill', 'ico-on')</button>
            <span class="track__dur">{{ Html::duration($track->duration) }}</span>
            <span class="track__tools">
                <button class="icon-btn icon-btn--sm" data-action="track-menu" aria-label="More options for {{ $track->title }}">@icon('more')</button>
                @if ($sortable)<span class="track__grip" data-grip aria-hidden="true" title="Drag to reorder">@icon('grip')</span>@endif
            </span>
        </li>
    @endforeach
</ol>
