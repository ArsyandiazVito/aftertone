@php($liked = \App\Support\Boot::likedIds(auth()->user()))
@if ($error === 'search-needs-key')
    @include('partials.youtube-intro', ['canSearch' => false])
@elseif ($error)
    <div class="empty">
        <div class="empty__icon">@icon('alert')</div>
        <h3 class="empty__title">YouTube unavailable</h3>
        <p class="empty__text">{{ $error }}</p>
    </div>
@elseif ($q === '')
    @include('partials.youtube-intro', ['canSearch' => $canSearch])
@elseif (! count($items))
    @include('partials.empty', ['icon' => 'search', 'title' => 'No YouTube videos for "'.$q.'"', 'text' => 'Try other words, or paste the video link directly.'])
@else
    <section class="section section--tight">
        <header class="section-head">
            <div class="section-head__text">
                <h2 class="section-head__title">{{ $isLink ? 'YouTube link' : 'From YouTube' }}</h2>
                <p class="section-head__sub">Plays in YouTube's player · like, queue or add to a playlist to keep it in AFTERTONE</p>
            </div>
        </header>
        <ol class="tracks tracks--no-album tracks--yt" data-tracklist data-context="YouTube: {{ $q }}">
            @foreach ($items as $i => $v)
                @php($kt = $known[$v['id']] ?? null)
                @php($isLiked = $kt && in_array($kt->id, $liked, true))
                <li class="track" data-yt="{{ $v['id'] }}"
                    @if ($kt) data-id="{{ $kt->id }}" data-track="{{ Html::json($kt->toPlayer($liked)) }}" @endif>
                    <span class="track__num">
                        <span class="track__idx">{{ $i + 1 }}</span>
                        <span class="track__eq" aria-hidden="true"><i></i><i></i><i></i></span>
                        <button class="track__play" data-action="play-row" aria-label="Play {{ $v['title'] }}">@icon('play')</button>
                    </span>
                    <div class="track__main">
                        <div class="cover track__cover cover--wide" style="--h: {{ Html::hue($v['id']) }}"><img src="{{ $v['thumb'] }}" alt="" loading="lazy" referrerpolicy="no-referrer"></div>
                        <div class="track__text">
                            <span class="track__title">{{ $kt->title ?? $v['title'] }}<span class="badge badge--yt">YT</span></span>
                            <span class="track__artists">{{ $kt ? $kt->artistNames() : $v['artist'] }} <span class="muted">· {{ $v['channel'] }}</span></span>
                        </div>
                    </div>
                    <span class="track__meta"></span>
                    <button class="icon-btn icon-btn--sm like-btn" @if($kt) data-like="{{ $kt->id }}" @else data-like-yt="{{ $v['id'] }}" @endif aria-pressed="{{ $isLiked ? 'true' : 'false' }}" aria-label="Save to Liked Songs">@icon('heart', 'ico-off')@icon('heart-fill', 'ico-on')</button>
                    <span class="track__dur">{{ $v['duration'] ? Html::duration($v['duration']) : '—' }}</span>
                    <span class="track__tools">
                        <button class="icon-btn icon-btn--sm" data-action="track-menu" aria-label="More options for {{ $v['title'] }}">@icon('more')</button>
                    </span>
                </li>
            @endforeach
        </ol>
        <p class="fineprint">Results from the YouTube Data API. Videos that can’t be embedded are left out.</p>
    </section>
@endif
